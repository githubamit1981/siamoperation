{{-- Export realisation: whether the sale proceeds have come home. Shown on export jobs to those who may see the register. --}}
<div class="card mb-3">
    <div class="card-header">
        <h2><i class="bi bi-currency-exchange me-1"></i> Export realisation</h2>
        @if ($realisation)
            <a href="{{ route('export-realisation.show', $realisation) }}" class="btn btn-sm btn-outline-secondary">Open</a>
        @else
            @can('export_realisation.create')
                <form method="POST" action="{{ route('export-realisation.store', $job) }}">@csrf<button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-plus-lg me-1"></i> Track realisation</button></form>
            @endcan
        @endif
    </div>
    <div class="card-body">
        @if ($realisation)
            @php $state = $realisation->status(); @endphp
            <span class="badge-soft badge-{{ ['realised' => 'green', 'overdue' => 'red', 'due_soon' => 'amber', 'part' => 'blue', 'pending' => 'grey'][$state] }}">{{ ['realised' => 'Realised', 'overdue' => 'Overdue', 'due_soon' => 'Due soon', 'part' => 'Part received', 'pending' => 'Pending'][$state] }}</span>
            <span class="num d-inline-block ms-md-2" style="white-space: normal;">{{ $realisation->currency->code }} {{ number_format($realisation->received(), 2) }} of {{ number_format((float) $realisation->invoice_value, 2) }} received &middot; due by @shortdate($realisation->due_on)</span>
        @else
            <span class="text-muted-2">Not being tracked. Tracking follows the money from the shipping bill until it is received and the BRC is in hand.</span>
        @endif
    </div>
</div>
