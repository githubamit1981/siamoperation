@extends('layouts.app')

@section('title', 'Agent ledger')

@section('content')
    <div class="page-head">
        <div>
            <h1>Agent ledger</h1>
            <p>What each overseas agent and co-loader owes the company, and what the company owes them. Agents themselves are kept under Master data &rsaquo; Agents.</p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6"><div class="stat-card tone-green"><div class="stat-label">Agents owe us</div><div class="stat-value num">₹ @money($owedToUs)</div></div></div>
        <div class="col-6"><div class="stat-card tone-red"><div class="stat-label">We owe agents</div><div class="stat-value num">₹ @money($weOwe)</div></div></div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Agent</th><th class="d-none d-md-table-cell">Country</th><th class="text-center">Entries</th><th class="text-end">Balance by currency</th><th class="text-end">Balance (₹)</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td><a href="{{ route('agent-ledger.show', $row['agent']) }}" class="table-link fw-650">{{ $row['agent']->name }}</a><div class="text-muted-2 num" style="font-size: .74rem;">{{ $row['agent']->code }}</div></td>
                            <td class="d-none d-md-table-cell">{{ $row['agent']->country?->name ?? '-' }}</td>
                            <td class="text-center num">{{ $row['entries'] }}</td>
                            <td class="text-end num">@forelse ($row['balance']['by_currency'] as $b){{ $b['code'] }} {{ number_format($b['balance'], 2) }}<br>@empty - @endforelse</td>
                            <td class="text-end num fw-650 {{ $row['balance']['inr'] > 0 ? 'text-success' : ($row['balance']['inr'] < 0 ? 'text-danger' : '') }}">{{ number_format(abs($row['balance']['inr']), 2) }} {{ $row['balance']['inr'] > 0 ? 'Dr' : ($row['balance']['inr'] < 0 ? 'Cr' : '') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted-2 py-5">No agents yet. Add them under Master data &rsaquo; Agents.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="text-muted-2 mt-2" style="font-size: .76rem;">Dr: the agent owes the company. Cr: the company owes the agent.</div>
@endsection
