<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerDocumentRequest;
use App\Models\DocumentType;
use App\Models\Job;
use App\Models\LoginLog;
use App\Models\PaymentAdvice;
use App\Models\Role;
use App\Models\User;
use App\Services\Mail\PortalMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff side of the customer portal, second part: who has a login (and when they last used it), inviting existing
 * customers, asking a customer for a document on a shipment, and checking the payments customers report.
 */
class CustomerPortalAccountsController extends Controller
{
    /** How long an invitation link works. */
    public const INVITE_DAYS = 7;

    public function __construct(private PortalMailer $mailer)
    {
    }

    // ------------------------------------------------------------------------------------------------ logins and invitations

    public function logins(Request $request): View
    {
        $this->authorize('customer_portal.view');

        $term = trim((string) $request->input('q'));
        $matches = fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%");

        // One group per customer, its logins underneath; a search on a person's name or email keeps their whole company.
        // Every active customer is listed, with or without a login, so a first login is added the same way as the next.
        $show = $request->input('show');
        $customers = Customer::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('portalLogins'))
            ->when($show === 'with', fn ($q) => $q->whereHas('portalLogins'))
            ->when($show === 'without', fn ($q) => $q->whereDoesntHave('portalLogins'))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%")
                ->orWhereHas('portalLogins', $matches)))
            ->with(['portalLogins' => fn ($q) => $q->orderByDesc('is_active')->orderByDesc('last_login_at')->orderBy('name')])
            ->orderBy('name')
            ->paginate(\App\Support\Pager::size(15))->withQueryString();

        $loginIds = $customers->flatMap(fn ($c) => $c->portalLogins->pluck('id'));
        $max = \App\Services\Portal\PortalLogins::max();

        return view('customer-portal.logins', [
            'customers' => $customers,
            'max' => $max,
            'downloads' => \App\Models\ActivityLog::where('event', 'downloaded')->whereIn('user_id', $loginIds)
                ->where('created_at', '>=', now()->subDays(30))->selectRaw('user_id, count(*) as n')->groupBy('user_id')->pluck('n', 'user_id'),
            // Active customers with a place left: the ones a login can be added to.
            'invitable' => Customer::where('is_active', true)
                ->withCount(['portalLogins as active_logins' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('name')->get(['id', 'name', 'code', 'email'])
                ->filter(fn ($c) => $c->active_logins < $max)->values(),
            'term' => $term,
            'show' => $show,
            'counts' => CustomerPortalAdminController::counts(),
        ]);
    }

    /** Creates a login for a person at an existing customer and emails a link to choose the password, up to the limit (PortalLogins). */
    public function invite(Request $request): RedirectResponse
    {
        $this->authorize('customer_portal.approve');

        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
        ], ['email.unique' => 'That email already has a login.']);

        $customer = Customer::findOrFail($data['customer_id']);
        abort_unless($customer->is_active, 422, 'This customer is not active.');

        if (! \App\Services\Portal\PortalLogins::hasRoom($customer)) {
            return back()->withInput()->with('error', \App\Services\Portal\PortalLogins::fullMessage($customer));
        }

        $user = User::create([
            'name' => strip_tags($data['name']), 'email' => strtolower($data['email']),
            // A random password nobody knows: the customer chooses their own from the link.
            'password' => Str::password(32),
            'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'), 'customer_id' => $customer->id,
            'timezone' => 'Asia/Kolkata', 'is_active' => true, 'must_change_password' => false,
        ]);

        $this->sendInvitation($user, $request->user());

        return back()->with('success', "Invitation sent to {$user->email} for {$customer->name}. The link works for " . self::INVITE_DAYS . ' days.');
    }

    public function resendInvite(Request $request, User $user): RedirectResponse
    {
        $this->authorize('customer_portal.approve');
        abort_unless($user->customer_id && $user->role?->slug === Role::CUSTOMER, 404);

        if ($user->password_changed_at !== null) {
            return back()->with('error', "{$user->name} has already set a password. If they forgot it, they can use \"Forgot password\" on the sign-in page.");
        }

        $this->sendInvitation($user, $request->user());

        return back()->with('success', "Invitation sent again to {$user->email}.");
    }

    /** The link carries a fingerprint of the current password, so it stops working once a password has been chosen. */
    public static function invitationLink(User $user): string
    {
        return URL::temporarySignedRoute('customer.invitation', now()->addDays(self::INVITE_DAYS), [
            'user' => $user->id, 'h' => substr(hash_hmac('sha256', (string) $user->password, (string) config('app.key')), 0, 20),
        ]);
    }

    private function sendInvitation(User $user, User $by): void
    {
        $user->forceFill(['invited_at' => now()])->save();
        $this->mailer->invitation($user->load('customer'), self::invitationLink($user), self::INVITE_DAYS, $by);
    }

    // ------------------------------------------------------------------------------------------------ documents asked of the customer

    public function requestDocument(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('customer_portal.edit');

        $data = $request->validate([
            'document_type_id' => ['nullable', 'exists:document_types,id', 'required_without:title'],
            'title' => ['nullable', 'string', 'max:191'],
            'due_on' => ['nullable', 'date', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $title = trim((string) ($data['title'] ?? '')) ?: DocumentType::find($data['document_type_id'])?->name;

        $documentRequest = CustomerDocumentRequest::create([
            'customer_id' => $job->customer_id, 'job_id' => $job->id, 'document_type_id' => $data['document_type_id'] ?? null,
            'title' => strip_tags($title), 'note' => isset($data['note']) ? strip_tags($data['note']) : null, 'due_on' => $data['due_on'] ?? null,
            'status' => 'open', 'requested_by' => $request->user()->id,
        ]);

        $hasLogin = PortalMailer::customerLogins((int) $job->customer_id)->isNotEmpty();

        return back()->with('success', "Asked {$job->customer?->name} for \"{$documentRequest->title}\". "
            . ($hasLogin ? 'It shows on their portal dashboard until they send it.' : 'They have no portal login yet, so ask them directly too.'));
    }

    public function cancelRequest(Request $request, CustomerDocumentRequest $documentRequest): RedirectResponse
    {
        $this->authorize('customer_portal.edit');
        abort_unless($documentRequest->status === 'open', 422, 'Only an open request can be cancelled.');

        $documentRequest->update(['status' => 'cancelled']);

        return back()->with('success', "Request for \"{$documentRequest->title}\" cancelled; it no longer shows to the customer.");
    }

    // ------------------------------------------------------------------------------------------------ payment advices

    public function payments(Request $request): View
    {
        $this->authorize('customer_portal.view');

        $status = $request->input('status', 'submitted');

        return view('customer-portal.payments', [
            'advices' => PaymentAdvice::query()->with(['customer', 'invoice', 'receipt', 'submitter', 'reviewer'])
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(\App\Support\Pager::size(25))->withQueryString(),
            'status' => $status,
            'counts' => CustomerPortalAdminController::counts(),
        ]);
    }

    public function paymentFile(PaymentAdvice $advice): StreamedResponse
    {
        $this->authorize('customer_portal.view');
        abort_unless($advice->file_path && Storage::disk('local')->exists($advice->file_path), 404);

        return Storage::disk('local')->download($advice->file_path, $advice->original_name);
    }

    public function rejectPayment(Request $request, PaymentAdvice $advice): RedirectResponse
    {
        $this->authorize('receipts.create');
        abort_unless($advice->status === 'submitted', 422, 'This payment advice has already been checked.');

        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $advice->update(['status' => 'rejected', 'rejection_reason' => strip_tags($data['reason']), 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        $this->mailer->paymentReviewed($advice);

        return back()->with('success', "Payment advice {$advice->reference_no} marked as not matched; the customer has been told why.");
    }

    /** Called when the receipt is recorded from an advice: links the two and tells the customer. */
    public static function confirmFromReceipt(PaymentAdvice $advice, \App\Models\Receipt $receipt, User $by): void
    {
        if ($advice->status !== 'submitted' || $advice->customer_id !== $receipt->customer_id) {
            return;
        }

        $advice->update(['status' => 'confirmed', 'receipt_id' => $receipt->id, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
        app(PortalMailer::class)->paymentReviewed($advice);
    }
}
