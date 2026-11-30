<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Services\Jobs\SeaBooking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The carrier booking of a sea job, its cut-offs, and its house B/L number. */
class SeaBookingController extends Controller
{
    public function __construct(private readonly SeaBooking $booking)
    {
    }

    public function update(Request $request, Job $job): RedirectResponse
    {
        $this->guard($request, $job);

        $data = $request->validate([
            'load_type' => ['nullable', Rule::in(array_keys(Job::LOAD_TYPES))],
            'freight_terms' => ['nullable', Rule::in(array_keys(Job::FREIGHT_TERMS))],
            'booking_no' => ['nullable', 'string', 'max:60'],
            'booking_on' => ['nullable', 'date'],
            'booking_valid_until' => ['nullable', 'date', 'after_or_equal:booking_on'],
            'equipment_requested' => ['nullable', 'string', 'max:120'],
            'empty_depot' => ['nullable', 'string', 'max:191'],
            'si_cut_off_on' => ['nullable', 'date'],
            'vgm_cut_off_on' => ['nullable', 'date'],
            'cut_off_on' => ['nullable', 'date'],
            'si_sent_on' => ['nullable', 'date'],
            'mawb_no' => ['nullable', 'string', 'max:60'],
        ], [
            'booking_valid_until.after_or_equal' => 'The booking cannot expire before the day it was made.',
        ]);

        $job->update($data);

        return back()->with('success', 'Carrier booking saved.');
    }

    public function issueHbl(Request $request, Job $job): RedirectResponse
    {
        $this->guard($request, $job);

        if (filled($job->hbl_awb_cn_no)) {
            return back()->with('error', "This job already has house B/L no {$job->hbl_awb_cn_no}.");
        }

        if (! $job->billing_entity_id || ! $job->financial_year_id) {
            return back()->with('error', 'Set the booking account and financial year on the job before issuing a house B/L number.');
        }

        $number = $this->booking->issueHbl($job);

        return back()->with('success', "House B/L no {$number} issued.");
    }

    private function guard(Request $request, Job $job): void
    {
        $this->authorize('jobs.edit');
        abort_if($request->user()->isOperationScoped() && ! in_array($job->operation_type, $request->user()->allowedOperationTypes(), true), 404);
        abort_unless($this->booking->applies($job), 404);
        abort_if($job->isClosed(), 403, 'This job is closed.');
    }
}
