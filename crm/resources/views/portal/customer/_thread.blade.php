{{-- A query's messages, oldest first. $staffSide: whose view this is (decides the attachment link and the "us/them" wording). --}}
<div class="d-flex flex-column gap-3">
    @foreach ($messages as $message)
        @php $mine = $staffSide ? $message->from_staff : ! $message->from_staff; @endphp
        <div class="p-3 rounded" style="max-width: 88%; {{ $mine ? 'margin-left:auto; background: var(--bs-primary-bg-subtle, #e7f0ff);' : 'background: var(--surface-2, #f4f6f9);' }}">
            <div class="d-flex justify-content-between gap-3 mb-1" style="font-size:.76rem;">
                <strong>{{ $message->from_staff ? ($staffSide ? ($message->author?->name ?? 'Staff') : 'Example Logistics') : ($message->author?->name ?? 'Customer') }}</strong>
                <span class="text-muted-2 num">{{ $message->created_at->format('d M Y H:i') }}</span>
            </div>
            <div style="white-space: pre-line; font-size:.9rem;">{{ $message->body }}</div>
            @if ($message->attachment_path)
                <div class="mt-2" style="font-size:.82rem;">
                    <a data-download href="{{ $staffSide ? route('customer-portal.queries.attachment', $message) : route('portal.queries.attachment', $message) }}"><i class="bi bi-paperclip"></i> {{ $message->attachment_name }}</a>
                </div>
            @endif
        </div>
    @endforeach
</div>
