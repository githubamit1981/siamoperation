<?php

namespace Tests\Support;

use App\Models\BillingEntity;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Job;
use App\Models\User;

/** Helpers for feature tests that need admin, a scoped user or a freshly booked job. */
trait MakesJobs
{
    protected User $admin;

    protected function signInAsAdmin(): void
    {
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->admin->forceFill(['must_change_password' => false])->save();
        $this->actingAs($this->admin);
    }

    protected function userNamed(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    /** The fields the job form posts. */
    protected function jobPayload(string $mode = 'sea', string $type = 'export', array $overrides = []): array
    {
        $customerId = $overrides['customer_id'] ?? Customer::firstOrFail()->id;

        return $overrides + [
            'quotation_id' => $this->approvedQuotationId($customerId, $mode, $type),
            'job_date' => now()->toDateString(), 'financial_year_id' => FinancialYear::where('is_current', true)->value('id'),
            'billing_entity_id' => BillingEntity::where('short_code', 'SLPL')->value('id'), 'shipment_type' => $type, 'operation_type' => $mode,
            'customer_id' => $customerId, 'weight_type' => 'KGS', 'exchange_rate' => 1, 'status' => 'confirmed',
            'currency_id' => Currency::where('code', 'INR')->value('id'),
        ];
    }

    /** Books a job through the real form so numbering, status history and validation are all exercised. */
    protected function makeJob(string $mode = 'sea', string $type = 'export', array $extra = []): Job
    {
        $this->post('/jobs', $this->jobPayload($mode, $type))->assertSessionHasNoErrors();

        $job = Job::latest('id')->firstOrFail();

        if ($extra) {
            $job->forceFill($extra)->save();
        }

        return $job;
    }
}
