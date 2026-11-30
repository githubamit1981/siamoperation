<?php

namespace App\Http\Controllers;

use App\Models\AppDevice;
use App\Models\Designation;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use App\Models\UserOperationType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('users.view');

        $users = User::query()
            ->with(['role', 'designation', 'operationTypes'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = $request->input('q');
                $q->where(fn ($s) => $s->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"));
            })
            ->when($request->filled('role_id'), fn ($q) => $q->where('role_id', $request->input('role_id')))
            ->orderBy('name')
            ->paginate(\App\Support\Pager::size(25))
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->get(),
            'deletionRequests' => auth()->user()->hasPermission('users.edit')
                ? \App\Models\AccountDeletionRequest::with(['user.customer', 'user.vendor'])->whereHas('user')->where('status', 'pending')->oldest()->get()
                : collect(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('users.create');

        return view('users.form', $this->formData() + ['user' => new User(['is_active' => true, 'timezone' => 'Asia/Kolkata'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('users.create');

        $data = $this->validated($request);
        $password = $data['password'] ?? Str::password(14);

        $user = DB::transaction(function () use ($data, $password, $request) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'employee_code' => $data['employee_code'] ?? null,
                'phone' => $data['phone'] ?? null,
                'role_id' => $data['role_id'],
                'customer_id' => $this->portalLink($data, 'customer_id', Role::CUSTOMER),
                'vendor_id' => $this->portalLink($data, 'vendor_id', Role::TRANSPORTER),
                'designation_id' => $data['designation_id'] ?? null,
                'timezone' => $data['timezone'],
                'is_active' => $request->boolean('is_active'),
                'password' => $password,
                'must_change_password' => true,
                'email_verified_at' => now(),
            ]);

            $this->syncOperationTypes($user, $request->input('operation_types', []));

            return $user;
        });

        // The welcome email carries the sign-in address, never the temporary password.
        if ($user->is_active) {
            app(\App\Services\Mail\JobMailer::class)->userCreated($user->load('role'));
        }

        return redirect()->route('users.index')->with(
            'success',
            "User created. Temporary password: {$password} — they must change it at first sign-in."
        );
    }

    public function edit(User $user): View
    {
        $this->authorize('users.edit');

        return view('users.form', $this->formData() + compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('users.edit');

        $data = $this->validated($request, $user);

        DB::transaction(function () use ($user, $data, $request) {
            $user->update([
                'name' => $data['name'],
                'email' => $data['email'],
                'employee_code' => $data['employee_code'] ?? null,
                'phone' => $data['phone'] ?? null,
                'role_id' => $data['role_id'],
                'customer_id' => $this->portalLink($data, 'customer_id', Role::CUSTOMER),
                'vendor_id' => $this->portalLink($data, 'vendor_id', Role::TRANSPORTER),
                'designation_id' => $data['designation_id'] ?? null,
                'timezone' => $data['timezone'],
                'is_active' => $request->boolean('is_active'),
            ]);

            if (! empty($data['password'])) {
                $user->update(['password' => $data['password'], 'must_change_password' => true]);
            }

            $this->syncOperationTypes($user, $request->input('operation_types', []));
        });

        return redirect()->route('users.index')->with('success', 'User updated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('users.delete');

        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        // A removed login has nothing left to close: its open deletion requests are done.
        \App\Models\AccountDeletionRequest::where('user_id', $user->id)->where('status', \App\Models\AccountDeletionRequest::PENDING)
            ->update(['status' => \App\Models\AccountDeletionRequest::DONE, 'handled_by' => $request->user()->id, 'handled_at' => now()]);

        $user->delete();

        return redirect()->route('users.index')->with('success', 'User deactivated and removed.');
    }

    /** Signs one of the user's phones out of the app. */
    public function revokeDevice(User $user, AppDevice $device): RedirectResponse
    {
        $this->authorize('users.edit');
        abort_unless($device->user_id === $user->id, 404);

        $device->revoke();

        return back()->with('success', "{$device->device_name} has been signed out for {$user->name}.");
    }

    /** Unlocks an account that tripped the failed-attempt lockout. */
    public function unlock(User $user): RedirectResponse
    {
        $this->authorize('users.edit');

        // forceFill: the lockout fields are deliberately not mass-assignable, so update() would drop them.
        $user->forceFill(['locked_until' => null, 'failed_login_attempts' => 0])->save();

        return back()->with('success', "{$user->name}'s account has been unlocked.");
    }

    /** For someone who has lost their phone and every recovery code: an Admin switches their two-step sign-in off so they can set it up again. */
    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $this->authorize('users.edit');

        // Written straight to the table: saving through the model would decrypt the old secret to compare it, and a
        // secret that can no longer be decrypted (another APP_KEY) is exactly the one an admin needs to clear.
        User::whereKey($user->id)->update(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);

        \App\Models\ActivityLog::create([
            'user_id' => $request->user()->id,
            'event' => 'two_factor_reset',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'description' => $user->email,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        return back()->with('success', "Two-step sign-in has been reset for {$user->name}. They can set it up again from their profile.");
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email' . ($user ? ",{$user->id}" : '')],
            'employee_code' => ['nullable', 'string', 'max:40', 'unique:users,employee_code' . ($user ? ",{$user->id}" : '')],
            'phone' => ['nullable', 'string', 'max:30'],
            'role_id' => ['required', 'exists:roles,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'vendor_id' => ['nullable', 'exists:vendors,id'],
            'designation_id' => ['nullable', 'exists:designations,id'],
            'timezone' => ['required', 'string', 'max:64'],
            'password' => [$user ? 'nullable' : 'nullable', 'confirmed', Password::min(10)->letters()->numbers()],
            'operation_types' => ['nullable', 'array'],
            'operation_types.*' => ['in:road,rail,sea,air'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * The customer or transporter a portal account belongs to. A portal role must be tied to one; a staff role must not
     * be, so a stray link can never leave a staff account half-scoped.
     */
    private function portalLink(array $data, string $field, string $slug): ?int
    {
        $isThatRole = Role::whereKey($data['role_id'])->value('slug') === $slug;

        if ($isThatRole && empty($data[$field])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $field => $slug === Role::CUSTOMER ? 'Choose the customer this login belongs to.' : 'Choose the transporter this login belongs to.',
            ]);
        }

        return $isThatRole ? (int) $data[$field] : null;
    }

    /** No rows means unrestricted, which is how Admin and Finance are set up. */
    private function syncOperationTypes(User $user, array $types): void
    {
        $user->operationTypes()->delete();

        foreach (array_unique($types) as $type) {
            UserOperationType::create(['user_id' => $user->id, 'operation_type' => $type]);
        }
    }

    private function formData(): array
    {
        return [
            'roles' => Role::where('is_active', true)->orderBy('name')->get(),
            'designations' => Designation::where('is_active', true)->orderBy('name')->get(),
            'customers' => \App\Models\Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'transporters' => \App\Models\Vendor::where('is_transporter', true)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'modes' => Job::OPERATION_TYPES,
            'timezones' => ['Asia/Kolkata', 'Asia/Dhaka', 'Asia/Kathmandu', 'Asia/Thimphu', 'UTC', 'Europe/Amsterdam', 'Asia/Singapore', 'Asia/Shanghai'],
        ];
    }
}
