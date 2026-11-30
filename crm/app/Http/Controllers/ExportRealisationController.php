<?php

namespace App\Http\Controllers;

use App\Models\ExportRealisation;
use App\Models\ExportRealisationReceipt;
use App\Models\Job;
use App\Services\Accounts\ExportRealisations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The export realisation register: which shipments' sale proceeds have come home, which are late, and the incentives claimed. */
class ExportRealisationController extends Controller
{
    public function __construct(private readonly ExportRealisations $realisations)
    {
    }

    public function index(Request $request): View|StreamedResponse
    {
        $this->authorize('export_realisation.view');

        $rows = ExportRealisation::query()->with(['job.customer', 'currency', 'receipts'])->whereHas('job', fn ($j) => $j->visibleTo($request->user()))
            ->orderBy('due_on')->get()
            ->each(fn (ExportRealisation $r) => $r->setAttribute('state', $r->status()));

        if ($request->filled('status')) {
            $rows = $rows->where('state', $request->input('status'))->values();
        }

        if ($request->boolean('csv')) {
            $this->authorize('export_realisation.export');

            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, '﻿'); // UTF-8 mark, so Excel shows names in any language correctly
                fputcsv($out, ['Job', 'Customer', 'Shipping bill', 'SB date', 'Currency', 'Invoice value', 'Received', 'Outstanding', 'Due on', 'Status', 'BRC no', 'BRC date', 'Drawback', 'RoDTEP']);

                foreach ($rows as $r) {
                    fputcsv($out, [$r->job->job_no, $r->job->customer?->name, $r->job->sb_no, $r->job->sb_date?->format('Y-m-d'), $r->currency->code, $r->invoice_value, $r->received(), $r->outstanding(),
                        $r->due_on->format('Y-m-d'), $r->state, $r->brc_no, $r->brc_date?->format('Y-m-d'), $r->drawback_amount, $r->rodtep_amount]);
                }

                fclose($out);
            }, 'export-realisation.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('export-realisation.index', ['rows' => $rows, 'alerts' => $this->realisations->alerts($request->user()), 'days' => $this->realisations->days()]);
    }

    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('export_realisation.create');
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($job->id)->exists(), 404);

        try {
            $realisation = $this->realisations->open($job, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('export-realisation.show', $realisation)->with('success', 'Realisation tracking started. Due by ' . $realisation->due_on->format('d-m-Y') . '.');
    }

    public function show(Request $request, ExportRealisation $realisation): View
    {
        $this->authorize('export_realisation.view');
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($realisation->job_id)->exists(), 404);

        $realisation->load(['job.customer', 'currency', 'receipts.creator']);

        return view('export-realisation.show', ['realisation' => $realisation, 'state' => $realisation->status()]);
    }

    public function update(Request $request, ExportRealisation $realisation): RedirectResponse
    {
        $this->authorize('export_realisation.edit');
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($realisation->job_id)->exists(), 404);

        $data = $request->validate([
            'invoice_value' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'due_on' => ['required', 'date'],
            'bank_name' => ['nullable', 'string', 'max:191'],
            'ad_code' => ['nullable', 'string', 'max:30'],
            'brc_no' => ['nullable', 'string', 'max:60'],
            'brc_date' => ['nullable', 'date'],
            'drawback_amount' => ['nullable', 'numeric', 'min:0'],
            'drawback_received_on' => ['nullable', 'date'],
            'rodtep_amount' => ['nullable', 'numeric', 'min:0'],
            'rodtep_received_on' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        if ((float) $data['invoice_value'] < $realisation->received()) {
            return back()->withInput()->with('error', 'The invoice value cannot be less than the ' . number_format($realisation->received(), 2) . ' already received.');
        }

        $data['remarks'] = isset($data['remarks']) ? strip_tags($data['remarks']) : null;
        $realisation->update($data);

        return back()->with('success', 'Realisation details saved.');
    }

    public function receive(Request $request, ExportRealisation $realisation): RedirectResponse
    {
        $this->authorize('export_realisation.create');
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($realisation->job_id)->exists(), 404);

        $data = $request->validate([
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $this->realisations->receive($realisation->load('receipts', 'currency'), $data, $request->user());
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Remittance recorded.');
    }

    public function destroyReceipt(Request $request, ExportRealisation $realisation, ExportRealisationReceipt $receipt): RedirectResponse
    {
        $this->authorize('export_realisation.edit');
        abort_unless($receipt->export_realisation_id === $realisation->id, 404);
        abort_unless(Job::query()->visibleTo($request->user())->whereKey($realisation->job_id)->exists(), 404);

        $receipt->delete();

        return back()->with('success', 'Remittance removed.');
    }
}
