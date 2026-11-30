<?php

namespace Tests\Unit;

use App\Models\NotificationTemplate;
use App\Services\Push\PushLines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PushLinesTest extends TestCase
{
    use RefreshDatabase;

    public function test_line_with_and_without_reference(): void
    {
        $this->assertSame('Expense waiting for your approval · JOB/24-25/0153', PushLines::for('expense.submitted', 'JOB/24-25/0153'));
        $this->assertSame('New invoice', PushLines::for('portal.invoice_issued'));
        $this->assertSame('New update in Example Logistics', PushLines::for('something.unknown'));
    }

    public function test_group_comes_from_the_customer_preferences(): void
    {
        $this->assertSame('invoices', PushLines::group('portal.invoice_issued'));
        $this->assertNull(PushLines::group('expense.submitted'));
    }

    public function test_email_subject_never_changes_the_line(): void
    {
        $this->seed();
        NotificationTemplate::where('key', 'expense.submitted')->update(['subject' => 'Expense of {amount} to approve']);

        $this->assertSame('Expense waiting for your approval', PushLines::for('expense.submitted'));
    }
}
