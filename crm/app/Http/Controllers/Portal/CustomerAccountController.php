<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\CountryState;
use App\Models\CustomerSignup;
use App\Models\User;
use App\Services\Mail\PortalMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * The public side of the customer portal: its own sign-in page, forgotten password, and sign-up. A sign-up becomes a
 * login only after the email is confirmed and Admin approves it; until then sign-in explains where it stands.
 */
class CustomerAccountController extends Controller
{
    /** How long the email-confirmation link stays valid. */
    public const VERIFY_HOURS = 48;

    public function __construct(private PortalMailer $mailer)
    {
    }

    public function login(): View
    {
        return view('portal.auth.login');
    }

    public function forgot(): View
    {
        return view('portal.auth.forgot-password');
    }

    /** The page a customer's password-reset email opens. */
    public function resetForm(Request $request, string $token): View
    {
        return view('portal.auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function terms(): View
    {
        return view('portal.auth.terms');
    }

    public function signupForm(): View
    {
        return view('portal.auth.signup', [
            // Every country, as on the staff forms: a customer may be anywhere, not only where we already work.
            'countries' => \App\Models\Country::orderBy('name')->get(['id', 'name', 'iso2']),
            'defaultCountryId' => \App\Models\Country::where('iso2', 'IN')->value('id'),
        ]);
    }

    public function signup(Request $request): RedirectResponse
    {
        // A field people never see: anything typed into it is a bot.
        if (filled($request->input('website'))) {
            return redirect()->route('customer.signup.sent');
        }

        // A GSTIN or PAN is asked of a company in India only; one abroad has neither.
        $india = \App\Models\Country::where('iso2', 'IN')->value('id');
        $inIndia = (int) $request->input('country_id', $india) === (int) $india;

        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:191'],
            'gstin' => ['nullable', \Illuminate\Validation\Rule::requiredIf($inIndia && blank($request->input('pan'))), 'string', 'max:20', 'gstin'],
            'pan' => ['nullable', \Illuminate\Validation\Rule::requiredIf($inIndia && blank($request->input('gstin'))), 'string', 'max:20', 'pan'],
            'iec' => ['nullable', 'string', 'max:20'],
            'udyam_no' => ['nullable', 'string', 'max:30', 'udyam'],
            'msme_category' => ['nullable', 'required_with:udyam_no', 'in:micro,small,medium'],
            'address' => ['required', 'string', 'max:500'],
            'country_id' => ['required', 'exists:countries,id'],
            'country_state' => ['nullable', 'string', 'max:191'],
            'country_state_geocode' => ['nullable', 'string', 'max:20'],
            'city' => ['required', 'string', 'max:120'],
            'pincode' => ['nullable', 'string', 'max:20'],
            'contact_name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191'],
            'mobile' => ['required', 'string', 'max:30'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()->symbols()],
            'gst_certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:200'],
            'pan_card' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:200'],
            'terms' => ['accepted'],
        ], [
            'gstin.required' => 'Enter the company GSTIN, or its PAN if it has no GSTIN.',
            'pan.required' => 'Enter the company PAN, or its GSTIN.',
            'country_id.required' => 'Choose the country the company is in.',
            'terms.accepted' => 'Please accept the terms of use and privacy notice to continue.',
            'gst_certificate.max' => 'The GST certificate can be at most 200 KB. Please send a smaller scan.',
            'pan_card.max' => 'The PAN card can be at most 200 KB. Please send a smaller scan.',
        ]);

        $email = strtolower(trim($data['email']));
        $gstin = filled($data['gstin'] ?? null) ? strtoupper(trim($data['gstin'])) : null;

        if (User::where('email', $email)->exists()) {
            return back()->withInput()->withErrors(['email' => 'This email already has an account. Sign in, or use "Forgot password".']);
        }

        $open = CustomerSignup::where('email', $email)->whereIn('status', [CustomerSignup::PENDING, CustomerSignup::APPROVED])->first();
        if ($open) {
            return back()->withInput()->withErrors(['email' => $open->status === CustomerSignup::PENDING
                ? 'A request with this email is already waiting for approval. We will email you once it is decided.'
                : 'This email already has an account. Sign in, or use "Forgot password".']);
        }

        // A company already at its most portal logins: the person asks a colleague, or the company, instead.
        $existing = $gstin ? \App\Models\Customer::where('gstin', $gstin)->first() : null;
        if ($existing && ! \App\Services\Portal\PortalLogins::hasRoom($existing)) {
            return back()->withInput()->withErrors(['gstin' => 'This company already has all the logins it is allowed. Ask a colleague who has one, or contact us.']);
        }

        // Signing up again before confirming simply replaces the earlier, unconfirmed request.
        CustomerSignup::where('email', $email)->where('status', CustomerSignup::UNVERIFIED)->get()->each(fn ($old) => $this->discard($old));

        $signup = new CustomerSignup();
        $signup->forceFill([
            'company_name' => strip_tags($data['company_name']), 'gstin' => $gstin, 'pan' => filled($data['pan'] ?? null) ? strtoupper(trim($data['pan'])) : null,
            'udyam_no' => filled($data['udyam_no'] ?? null) ? \App\Support\TaxIds::normaliseUdyam($data['udyam_no']) : null,
            'msme_category' => filled($data['udyam_no'] ?? null) ? ($data['msme_category'] ?? null) : null,
            'iec' => $data['iec'] ?? null, 'address' => strip_tags($data['address']), 'city' => strip_tags($data['city']),
            // The state is kept as given; it becomes a state record only when Admin approves (see CustomerSignups).
            'country_id' => $data['country_id'], 'state_name' => filled($data['country_state'] ?? null) ? strip_tags(trim($data['country_state'])) : null,
            'state_geocode' => $data['country_state_geocode'] ?? null, 'pincode' => $data['pincode'] ?? null,
            'contact_name' => strip_tags($data['contact_name']), 'email' => $email, 'mobile' => $data['mobile'],
            'password' => Hash::make($data['password']), 'status' => CustomerSignup::UNVERIFIED,
            'terms_accepted_at' => now(), 'terms_ip' => $request->ip(), 'terms_version' => CustomerSignup::TERMS_VERSION,
        ]);

        foreach (['gst_certificate', 'pan_card'] as $file) {
            if ($upload = $request->file($file)) {
                $signup->{$file . '_path'} = $upload->store('portal/signups', 'local');
                $signup->{$file . '_name'} = $upload->getClientOriginalName();
            }
        }

        $signup->save();

        $this->mailer->verifyEmail($signup, $this->verificationLink($signup), self::VERIFY_HOURS);

        return redirect()->route('customer.signup.sent')->with('signup_email', $email);
    }

    public function sent(): View
    {
        return view('portal.auth.signup-sent', ['email' => session('signup_email')]);
    }

    /** The emailed link: the signature proves the address is theirs. */
    public function verify(Request $request, CustomerSignup $signup): View
    {
        if ($signup->status === CustomerSignup::UNVERIFIED) {
            $signup->forceFill(['status' => CustomerSignup::PENDING, 'email_verified_at' => now()])->save();
            $this->mailer->signupWaiting($signup);
        }

        return view('portal.auth.signup-verified', ['signup' => $signup]);
    }

    public function verificationLink(CustomerSignup $signup): string
    {
        return URL::temporarySignedRoute('customer.signup.verify', now()->addHours(self::VERIFY_HOURS), $signup);
    }

    /** Where a sign-in by someone with no login yet stands, so the message can say so. Only told to someone who knows the password. */
    public static function pendingMessage(string $email, string $password): ?string
    {
        $signup = CustomerSignup::where('email', strtolower(trim($email)))->latest('id')->first();

        if (! $signup || ! Hash::check($password, $signup->password)) {
            return null;
        }

        return match ($signup->status) {
            CustomerSignup::UNVERIFIED => 'Please confirm your email address first: open the link we emailed you when you signed up.',
            CustomerSignup::PENDING => 'Your account is waiting for approval. We will email you as soon as it is approved.',
            CustomerSignup::REJECTED => 'Your account request was not approved' . ($signup->rejection_reason ? ': ' . $signup->rejection_reason : '.'),
            default => null,
        };
    }

    private function discard(CustomerSignup $signup): void
    {
        foreach (['gst_certificate_path', 'pan_card_path'] as $path) {
            if ($signup->{$path}) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($signup->{$path});
            }
        }

        $signup->delete();
    }
}
