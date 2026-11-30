{{-- Pick a freight rate card and drop its freight and surcharge lines into this draft. Needs $quotation and $rateCards. --}}
<div class="card mb-3">
    <div class="card-header">
        <h2><i class="bi bi-tags me-1"></i> Add from a rate card</h2>
        <span class="text-muted-2" style="font-size: .76rem;">{{ $quotation->direction === 'purchase' ? 'Buy rates' : 'Sell rates' }}, {{ \App\Models\FreightRate::MODES[$quotation->operation_type] ?? $quotation->operation_type }}</span>
    </div>
    @if ($rateCards->isEmpty())
        <div class="card-body text-muted-2">No valid rate card fits this mode and lane. Add one under <a href="{{ route('masters.list', 'freight-rates') }}">Master data &rsaquo; Freight Rate Cards</a>.</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Carrier</th><th>Basis</th><th class="text-end">Rate</th><th class="text-end d-none d-md-table-cell">Margin / unit</th><th class="d-none d-md-table-cell">Valid to</th><th style="width: 200px;">Quantity</th></tr></thead>
                <tbody>
                    @foreach ($rateCards as $card)
                        @php $buying = $quotation->direction === 'purchase'; @endphp
                        <tr>
                            <td><strong>{{ $card->vendor?->name }}</strong><div class="text-muted-2" style="font-size: .74rem;">{{ $card->originPort?->name ?? 'Any port' }} &rarr; {{ $card->destinationPort?->name ?? 'any port' }}@if ($card->transit_days) &middot; {{ $card->transit_days }} days @endif</div></td>
                            <td>{{ $card->basis_label }}</td>
                            <td class="text-end num">{{ $card->currency?->code }} {{ number_format($buying ? $card->buyPerUnit() : $card->sellPerUnit(), 2) }}@if ($card->surcharge_note)<div class="text-muted-2" style="font-size: .72rem;">incl. {{ $card->surcharge_note }}</div>@endif</td>
                            <td class="text-end num d-none d-md-table-cell">{{ $card->margin_label }}</td>
                            <td class="d-none d-md-table-cell">{{ $card->valid_to ? \App\Support\Format::date($card->valid_to) : 'Open' }}</td>
                            <td>
                                @can('quotations.edit')
                                    <form method="POST" action="{{ route('quotations.rate-card', $quotation) }}" class="d-flex gap-1">
                                        @csrf
                                        <input type="hidden" name="freight_rate_id" value="{{ $card->id }}">
                                        <input type="number" name="quantity" min="0.001" step="0.001" value="1" class="form-control form-control-sm text-end" aria-label="Quantity{{ $card->basis === 'per_kg' ? ' (chargeable weight in kg)' : '' }}" title="{{ $card->basis === 'per_kg' ? 'Enter the chargeable weight: the greater of gross and volumetric weight' : 'Quantity' }}" required>
                                        <button class="btn btn-sm btn-primary" type="submit">Add</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
