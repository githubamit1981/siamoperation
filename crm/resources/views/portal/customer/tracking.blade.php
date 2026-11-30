@extends('layouts.portal')

@section('title', 'Track ' . $job->job_no)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="{{ route('portal.track') }}" class="text-decoration-none" style="font-size:.86rem;"><i class="bi bi-arrow-left"></i> Track another shipment</a>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('portal.job', $job->id) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-text me-1"></i> Shipment details &amp; documents</a>
            <button type="button" class="btn btn-accent btn-sm" id="share-tracking" data-url="{{ route('portal.track.share', $job->id) }}"><i class="bi bi-share me-1"></i> Share tracking link</button>
        </div>
    </div>

    <div class="alert alert-info d-none align-items-center gap-2 flex-wrap" id="share-box" style="font-size:.86rem;">
        <i class="bi bi-link-45deg"></i>
        <span>Anyone with this link can follow this shipment (no prices or documents) until <strong id="share-until"></strong>:</span>
        <input type="text" id="share-link" class="form-control form-control-sm" readonly style="max-width: 460px;">
        <button type="button" class="btn btn-sm btn-primary" id="share-copy"><i class="bi bi-clipboard me-1"></i> Copy</button>
    </div>

    @include('portal.customer._tracking-body', ['job' => $job, 'public' => false])
@endsection

@push('scripts')
    <script>
        (function () {
            const button = document.getElementById('share-tracking');
            const box = document.getElementById('share-box');
            const input = document.getElementById('share-link');
            button?.addEventListener('click', async () => {
                button.disabled = true;
                try {
                    const response = await fetch(button.dataset.url, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, Accept: 'application/json' },
                    });
                    const data = await response.json();
                    input.value = data.url;
                    document.getElementById('share-until').textContent = data.expires;
                    box.classList.remove('d-none');
                    box.classList.add('d-flex');
                    input.select();
                } finally {
                    button.disabled = false;
                }
            });
            document.getElementById('share-copy')?.addEventListener('click', async () => {
                try { await navigator.clipboard.writeText(input.value); } catch (e) { input.select(); document.execCommand('copy'); }
                document.getElementById('share-copy').innerHTML = '<i class="bi bi-check2 me-1"></i> Copied';
            });
        })();
    </script>
@endpush
