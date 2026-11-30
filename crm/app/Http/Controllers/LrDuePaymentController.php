<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\LrRegister;
use App\Models\NumberSequence;
use App\Models\VendorPayment;
use App\Services\Mail\JobMailer;
use App\Services\Payables\JobPayables;
use App\Support\JobScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pays a truck's transporter advance or trip balance from the payments list (dashboard or Payments by job): records a
 * vendor payment to the transporter tied to the LR, stamps the LR as paid and works out its trip money again.
 * The balance is paid in full, and only once the advance is paid and no vendor bill carries the freight.
 */
class LrDuePaymentController extends Controller
{
    /** The most the advance can be: what the transporter is owed for the trip, the freight less TDS and any debit. */
    private static function advanceLimit(LrRegister $lr): float
    {
        return round((float) $lr->trip_freight - (float) $lr->tds_amount - (float) $lr->debit_amount, 2);
    }

    public function store(Request $request, LrRegister $lr, JobPayables $payables): RedirectResponse
    {
        $this->authorize('vendor_payments.create');

        abort_unless(JobScope::apply(LrRegister::whereKey($lr->id), $request->user(), 'job_id')->exists(), 404);

        $data = $request->validate([
            'part' => ['required', 'in:advance,balance'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:' . max(0.01, self::advanceLimit($lr))],
            'payment_date' => ['required', 'date'],
            'mode' => ['nullable', 'string', 'max:30'],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'back' => ['nullable', 'string', 'max:2000'],
        ], [], ['amount' => 'amount', 'payment_date' => 'payment date']);

        if (! $lr->transporter_id) {
            return back()->with('error', 'Set the transporter on the LR first.');
        }

        $result = DB::transaction(function () use ($lr, $data, $request, $payables) {
            $lr = LrRegister::lockForUpdate()->with(['freightExpense.vendorBill:id,bill_no,status', 'job:id,job_no'])->findOrFail($lr->id);
            $part = $data['part'];

            // Pay what the trip money comes to now (the transporter's TDS or the debit may have changed since it was saved).
            $lr->recalculateTripMoney();

            if (VendorPayment::where('lr_register_id', $lr->id)->where('lr_part', $part)->exists()) {
                return "The {$part} on LR {$lr->lr_no} is already paid.";
            }

            $due = collect($payables->duesOf($lr))->firstWhere('part', $part);
            if (! $due) {
                return "Nothing is due as the {$part} on LR {$lr->lr_no}.";
            }
            if ($due['blocked']) {
                return "LR {$lr->lr_no}: {$due['blocked']}.";
            }

            // The advance may be any amount up to the freight less TDS and debit; the balance is always paid in full.
            $amount = $part === 'advance' ? round((float) $data['amount'], 2) : $due['amount'];
            if ($part === 'advance' && $amount > self::advanceLimit($lr) + 0.001) {
                return "The advance on LR {$lr->lr_no} can be at most ₹ " . number_format(self::advanceLimit($lr), 2) . ' (freight less TDS and debit).';
            }

            $payment = VendorPayment::create([
                'payment_no' => NumberSequence::nextFor('vendor_payment', null, null, null, [
                    'prefix' => 'VP', 'padding' => 5, 'format' => '{PREFIX}/{SEQ}',
                ]),
                'vendor_id' => $lr->transporter_id,
                'lr_register_id' => $lr->id,
                'lr_part' => $part,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'currency_id' => Currency::where('code', 'INR')->value('id'),
                'mode' => $data['mode'] ?? null,
                'reference_no' => $data['reference_no'] ?? null,
                'is_advance' => true,
                'remarks' => "LR {$lr->lr_no} {$part}, job {$lr->job?->job_no}",
                'created_by' => $request->user()->id,
            ]);

            if ($part === 'advance') {
                $lr->advance_paid = $amount;
                $lr->advance_paid_on = $data['payment_date'];
            } else {
                $lr->balance_paid_on = $data['payment_date'];
            }
            $lr->recalculateTripMoney();
            $lr->save();

            return $payment;
        });

        if (is_string($result)) {
            return back()->with('error', $result);
        }

        app(JobMailer::class)->vendorPaid($result->fresh());

        $message = "Payment {$result->payment_no} recorded for LR {$lr->lr_no}.";
        $back = (string) ($data['back'] ?? '');
        $allowed = collect([url('/dashboard'), url('/payments-by-job')])->contains(fn ($start) => str_starts_with($back, $start));

        return ($allowed ? redirect()->to($back) : back())->with('success', $message);
    }
}
