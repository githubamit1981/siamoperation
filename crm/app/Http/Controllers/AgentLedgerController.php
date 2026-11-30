<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\AgentLedgerEntry;
use App\Models\Currency;
use App\Models\Job;
use App\Services\Accounts\AgentLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What each overseas agent owes the company and what the company owes them: the statement, new entries, reversals and profit share. */
class AgentLedgerController extends Controller
{
    public function __construct(private readonly AgentLedger $ledger)
    {
    }

    public function index(): View
    {
        $this->authorize('agent_ledger.view');

        $agents = Agent::query()->where('is_active', true)->orderBy('name')->get()->map(fn (Agent $agent) => [
            'agent' => $agent, 'balance' => $this->ledger->balance($agent), 'entries' => AgentLedgerEntry::where('agent_id', $agent->id)->count(),
        ]);

        return view('agent-ledger.index', [
            'rows' => $agents,
            'owedToUs' => $agents->sum(fn ($r) => max(0, $r['balance']['inr'])),
            'weOwe' => $agents->sum(fn ($r) => abs(min(0, $r['balance']['inr']))),
        ]);
    }

    public function show(Request $request, Agent $agent): View|StreamedResponse
    {
        $this->authorize('agent_ledger.view');

        $entries = AgentLedgerEntry::where('agent_id', $agent->id)->with(['currency', 'job', 'creator'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('entry_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('entry_date', '<=', $request->input('to')))
            ->orderBy('entry_date')->orderBy('id')->get();

        $running = 0.0;
        $entries->each(function (AgentLedgerEntry $e) use (&$running) {
            $running += $e->signed('amount_inr');
            $e->running_inr = round($running, 2);
        });

        if ($request->boolean('csv')) {
            $this->authorize('agent_ledger.export');

            return response()->streamDownload(function () use ($entries, $agent) {
                $out = fopen('php://output', 'w');
                fwrite($out, '﻿'); // UTF-8 mark, so Excel shows names in any language correctly
                fputcsv($out, ['Agent', $agent->name]);
                fputcsv($out, ['Date', 'Type', 'Job', 'Reference', 'Currency', 'Debit', 'Credit', 'Rate', 'Debit INR', 'Credit INR', 'Balance INR', 'Narration']);

                foreach ($entries as $e) {
                    $debit = $e->direction === 'debit';
                    fputcsv($out, [$e->entry_date->format('Y-m-d'), $e->categoryLabel(), $e->job?->job_no, $e->reference, $e->currency->code, $debit ? $e->amount : '', $debit ? '' : $e->amount,
                        $e->exchange_rate, $debit ? $e->amount_inr : '', $debit ? '' : $e->amount_inr, $e->running_inr, $e->narration]);
                }

                fclose($out);
            }, 'agent-statement-' . str($agent->name)->slug() . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('agent-ledger.show', [
            'agent' => $agent, 'entries' => $entries, 'balance' => $this->ledger->balance($agent),
            'currencies' => Currency::where('is_active', true)->orderBy('code')->get(['id', 'code']),
            'jobs' => Job::query()->visibleTo($request->user())->where(fn ($q) => $q->where('agent_id', $agent->id)->orWhere('coloader_id', $agent->id))->latest('id')->limit(100)->get(['id', 'job_no']),
            'reversed' => AgentLedgerEntry::where('agent_id', $agent->id)->whereNotNull('reversal_of_id')->pluck('reversal_of_id')->all(),
        ]);
    }

    public function store(Request $request, Agent $agent): RedirectResponse
    {
        $this->authorize('agent_ledger.create');

        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'category' => ['required', 'in:' . implode(',', array_keys(AgentLedgerEntry::CATEGORIES))],
            'direction' => ['nullable', 'in:debit,credit'],
            'currency_id' => ['required', 'exists:currencies,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'job_id' => ['nullable', 'exists:jobs,id'],
            'reference' => ['nullable', 'string', 'max:100'],
            'narration' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->ledger->record($agent, $data, $request->user());
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Entry recorded.');
    }

    public function reverse(Request $request, Agent $agent, AgentLedgerEntry $entry): RedirectResponse
    {
        $this->authorize('agent_ledger.create');
        abort_unless($entry->agent_id === $agent->id, 404);

        try {
            $this->ledger->reverse($entry, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Entry reversed with an opposite entry.');
    }

    public function profitShare(Request $request, Agent $agent): RedirectResponse
    {
        $this->authorize('agent_ledger.create');

        $data = $request->validate(['job_id' => ['required', 'exists:jobs,id'], 'percent' => ['required', 'numeric', 'gt:0', 'max:100']]);
        $job = Job::query()->visibleTo($request->user())->findOrFail($data['job_id']);

        try {
            $entry = $this->ledger->profitShare($agent, $job, (float) $data['percent'], $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Profit share of ' . number_format((float) $entry->amount, 2) . ' credited to the agent.');
    }
}
