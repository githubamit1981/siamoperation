{{-- Administrator housekeeping: only shown when there is something to act on --}}
@if ($system)
    @php
        $notes = array_filter([
            $system['sample_data'] ? ['tone' => 'amber', 'icon' => 'flask', 'text' => 'Illustrative sample data is loaded: the quotations, bills, invoices and receipts are examples, not real figures. Remove it before real work begins with php artisan siam:sample-data --purge.'] : null,
            $system['failed'] ? ['tone' => 'red', 'icon' => 'exclamation-octagon', 'text' => $system['failed'] . ' background ' . \Illuminate\Support\Str::plural('task', $system['failed']) . ' failed (mail or notifications). See php artisan queue:failed.'] : null,
            $system['queued'] > 20 ? ['tone' => 'amber', 'icon' => 'envelope-exclamation', 'text' => $system['queued'] . ' background tasks are waiting. If this keeps growing, the queue worker or scheduler is not running.'] : null,
        ]);
    @endphp
    @foreach ($notes as $note)
        <div class="dash-note dash-note--{{ $note['tone'] }} mb-3"><i class="bi bi-{{ $note['icon'] }}"></i><span>{{ $note['text'] }}</span></div>
    @endforeach
@endif
