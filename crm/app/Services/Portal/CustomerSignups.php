<?php

namespace App\Services\Portal;

use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerSignup;
use App\Models\NumberSequence;
use App\Models\Role;
use App\Models\User;
use App\Services\Mail\PortalMailer;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Turning a confirmed sign-up into a login, or turning it down. A customer company may have several logins (up to
 * PortalLogins::max()), and an existing customer (matched on GSTIN, which is public) is only ever linked when the
 * approver confirms the person represents it.
 */
class CustomerSignups
{
    public function __construct(private PortalMailer $mailer)
    {
    }

    /**
     * @param  bool  $confirmedRepresentative  the approver has checked the person really acts for the existing customer
     */
    public function approve(CustomerSignup $signup, User $approver, bool $confirmedRepresentative = false): User
    {
        if ($signup->status !== CustomerSignup::PENDING) {
            throw new RuntimeException('Only a sign-up with a confirmed email, waiting for approval, can be approved.');
        }

        if (User::where('email', $signup->email)->exists()) {
            throw new RuntimeException("A login with {$signup->email} already exists.");
        }

        $existing = $signup->existingCustomer();

        if ($existing && ! $confirmedRepresentative) {
            throw new RuntimeException("{$existing->name} is already a customer. Confirm that this person represents it before giving them access to its shipments and invoices.");
        }

        if ($existing && ! PortalLogins::hasRoom($existing)) {
            throw new RuntimeException(PortalLogins::fullMessage($existing));
        }

        $user = DB::transaction(function () use ($signup, $approver, $existing) {
            $customer = $existing ?? $this->createCustomer($signup, $approver);

            $user = new User();
            $user->forceFill([
                'name' => $signup->contact_name,
                'email' => $signup->email,
                'phone' => $signup->mobile,
                'role_id' => Role::where('slug', Role::CUSTOMER)->value('id'),
                'customer_id' => $customer->id,
                'password' => $signup->password,      // already hashed; the 'hashed' cast keeps it as it is
                'is_active' => true,
                'must_change_password' => false,       // they chose this password themselves when signing up
                'password_changed_at' => now(),
                'email_verified_at' => $signup->email_verified_at ?? now(),
            ])->save();

            $signup->forceFill([
                'status' => CustomerSignup::APPROVED, 'decided_by' => $approver->id, 'decided_at' => now(),
                'customer_id' => $customer->id, 'user_id' => $user->id, 'linked_existing' => $existing !== null,
            ])->save();

            return $user;
        });

        $this->mailer->approved($signup->fresh(['customer']));

        return $user;
    }

    public function reject(CustomerSignup $signup, User $approver, string $reason): void
    {
        if (! in_array($signup->status, [CustomerSignup::PENDING, CustomerSignup::UNVERIFIED], true)) {
            throw new RuntimeException('This sign-up has already been decided.');
        }

        $signup->forceFill([
            'status' => CustomerSignup::REJECTED, 'rejection_reason' => $reason, 'decided_by' => $approver->id, 'decided_at' => now(),
        ])->save();

        $this->mailer->rejected($signup);
    }

    /** A new customer on the master, from what the person entered; approved, since Admin is approving it now. */
    private function createCustomer(CustomerSignup $signup, User $approver): Customer
    {
        // The country chosen on the form (India for requests made before it was asked), and the state the person typed or
        // picked: matched to the master list now, or added to it, since Admin is the one approving.
        $countryId = $signup->country_id ?: Country::where('iso2', 'IN')->value('id');
        $stateId = \App\Models\CountryState::resolveByName($signup->state_name, $countryId, $signup->state_geocode) ?? $signup->country_state_id;
        $signup->forceFill(['country_id' => $countryId, 'country_state_id' => $stateId])->save();

        return Customer::create([
            'code' => NumberSequence::nextFor('customer', null, null, null, ['prefix' => 'SLPLC', 'format' => '{PREFIX}{SEQ}', 'padding' => 3]),
            'name' => $signup->company_name,
            'gstin' => $signup->gstin ? strtoupper($signup->gstin) : null,
            'pan' => $signup->pan ? strtoupper($signup->pan) : null,
            'udyam_no' => $signup->udyam_no,
            'msme_category' => $signup->msme_category,
            'iec' => $signup->iec,
            'address' => $signup->address,
            'city' => $signup->city,
            'country_id' => $countryId,
            'country_state_id' => $stateId,
            'pincode' => $signup->pincode,
            'email' => $signup->email,
            'phone' => $signup->mobile,
            'currency_id' => \App\Models\Currency::where('code', 'INR')->value('id'),
            'sanction_status' => 'clear',
            'is_active' => true,
            'kyc_verified_on' => now()->toDateString(),
            'approval_status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ]);
    }
}
