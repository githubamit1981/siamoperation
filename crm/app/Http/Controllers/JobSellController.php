<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\JobSellChange;
use App\Services\Jobs\JobSell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** The sell on the job's Cost and Sell tab: Admin's rate changes and extra charges, and advances received. */
class JobSellController extends Controller
{
    public function __construct(private JobSell $sell)
    {
    }

    public function changeRate(Request $request, Job $job): RedirectResponse
    {
        $this->admin($request, $job);
        $data = $request->validate([
            'line_key' => ['required', 'string', 'max:191'],
            'rate' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        // Said in full: which charge, from what to what, and what was quoted.
        $line = $job->costSheet?->lines->firstWhere('line_key', $data['line_key']);
        $was = (float) ($line?->sale_rate ?? 0);
        $quoted = (float) (\App\Models\JobSellChange::where('job_id', $job->id)->where('kind', 'rate')->where('line_key', $data['line_key'])->orderBy('id')->value('old_rate') ?? $was);
        $money = fn (float $v) => '₹ ' . \App\Support\Format::money($v);
        $message = 'Sell rate for ' . ($line?->description ?? 'the charge') . ' changed from ' . $money($was) . ' to ' . $money((float) $data['rate'])
            . ($quoted !== $was ? ' (quoted ' . $money($quoted) . ')' : '') . '. The cost sheet and margin are updated.';

        return $this->run(fn () => $this->sell->changeRate($job, $request->user(), $data['line_key'], (float) $data['rate'], $data['reason']), $job, $message);
    }

    public function resetRate(Request $request, Job $job): RedirectResponse
    {
        $this->admin($request, $job);
        $data = $request->validate(['line_key' => ['required', 'string', 'max:191']]);

        $line = $job->costSheet?->lines->firstWhere('line_key', $data['line_key']);
        $quoted = \App\Models\JobSellChange::where('job_id', $job->id)->where('kind', 'rate')->where('line_key', $data['line_key'])->orderBy('id')->value('old_rate');
        $message = 'Sell rate for ' . ($line?->description ?? 'the charge') . ' put back to the quoted rate'
            . ($quoted !== null ? ' ₹ ' . \App\Support\Format::money((float) $quoted) : '') . '. The cost sheet and margin are updated.';

        return $this->run(fn () => $this->sell->resetRate($job, $request->user(), $data['line_key']), $job, $message);
    }

    public function addExtra(Request $request, Job $job): RedirectResponse
    {
        $this->admin($request, $job);
        $data = $this->extraData($request);

        return $this->run(fn () => $this->sell->addExtra($job, $request->user(), $data['charge_head_id'] ?? null, $data['description'],
            (float) $data['quantity'], (float) $data['rate'], $data['reason']), $job, 'Extra sell charge added to the cost sheet.');
    }

    public function updateExtra(Request $request, JobSellChange $change): RedirectResponse
    {
        $this->admin($request, $change->job);
        abort_unless($change->kind === 'extra', 404);
        $data = $this->extraData($request);

        return $this->run(fn () => $this->sell->updateExtra($change, $request->user(), $data['charge_head_id'] ?? null, $data['description'],
            (float) $data['quantity'], (float) $data['rate'], $data['reason']), $change->job, 'Extra sell charge updated.');
    }

    public function removeExtra(Request $request, JobSellChange $change): RedirectResponse
    {
        $this->admin($request, $change->job);
        abort_unless($change->kind === 'extra', 404);

        return $this->run(fn () => $this->sell->removeExtra($change, $request->user()), $change->job, 'Extra sell charge removed.');
    }

    public function recordAdvance(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('receipts.create');
        $this->visible($request, $job);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'receipt_date' => ['required', 'date', 'before_or_equal:today'],
            'mode' => ['nullable', 'string', 'max:30'],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'remarks' => ['nullable', 'string', 'max:400'],
        ], [], ['receipt_date' => 'date received', 'reference_no' => 'reference']);

        return $this->run(function () use ($job, $request, $data) {
            $receipt = $this->sell->recordAdvance($job, $request->user(), $data);
            app(\App\Services\Mail\JobMailer::class)->receiptRecorded($receipt->fresh());
        }, $job, 'Advance recorded. It is applied to the job\'s invoice when the invoice is issued.');
    }

    public function applyAdvances(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('receipts.create');
        $this->visible($request, $job);
        $applied = $this->sell->applyAdvances($job);

        return $this->back($job, $applied > 0 ? '₹ ' . \App\Support\Format::money($applied) . ' of advance applied to the job\'s invoices.' : 'Nothing to apply: no unapplied advance, or no issued invoice with money owed.');
    }

    /** @return array<string, mixed> an extra sell charge, as added or corrected */
    private function extraData(Request $request): array
    {
        return $request->validate([
            'charge_head_id' => ['nullable', 'exists:charge_heads,id'],
            'description' => ['required', 'string', 'max:191'],
            'quantity' => ['required', 'numeric', 'min:0.0001', 'max:999999'],
            'rate' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
    }

    private function run(callable $action, Job $job, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->back($job, $message);
    }

    private function back(Job $job, string $message): RedirectResponse
    {
        return redirect()->route('jobs.show', $job)->withFragment('tab-money')->with('success', $message);
    }

    private function admin(Request $request, Job $job): void
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only Admin can change the sell.');
        $this->visible($request, $job);
    }

    private function visible(Request $request, Job $job): void
    {
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 404);
    }
}
