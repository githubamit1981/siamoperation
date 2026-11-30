@extends('layouts.app')

@section('title', 'Expiring documents')

@section('content')
    <div class="page-head">
        <div>
            <h1>Expiring documents</h1>
            <p>Anything already expired or due to expire within 60 days.</p>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Document</th>
                        <th class="d-none d-md-table-cell">Type</th>
                        <th>Attached to</th>
                        <th>Expires</th>
                        <th>State</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($documents as $document)
                        <tr>
                            <td>
                                <span class="fw-650">{{ $document->title }}</span>
                                <div class="text-muted-2" style="font-size: .74rem;">
                                    {{ $document->original_name }} &middot; {{ $document->humanSize() }}
                                </div>
                            </td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .82rem;">
                                {{ $document->documentType?->name ?? '—' }}
                            </td>
                            <td class="num" style="font-size: .82rem;">
                                @if ($document->documentable instanceof \App\Models\Job)
                                    <a href="{{ route('jobs.show', $document->documentable) }}" class="table-link">
                                        {{ $document->documentable->job_no }}
                                    </a>
                                @else
                                    {{ class_basename($document->documentable_type) }} #{{ $document->documentable_id }}
                                @endif
                            </td>
                            <td class="num">@shortdate($document->expires_on)</td>
                            <td>
                                @if ($document->isExpired())
                                    <span class="badge-soft badge-red">Expired</span>
                                @else
                                    <span class="badge-soft badge-amber">
                                        {{ (int) now()->diffInDays($document->expires_on) }} days left
                                    </span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a data-download href="{{ route('documents.download', $document) }}" class="icon-btn" aria-label="Download">
                                    <i class="bi bi-download"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-check-circle"></i>
                                    <p>Nothing expiring in the next 60 days.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($documents->total() > 0)
            <div class="card-body pt-3">{{ $documents->links() }}</div>
        @endif
    </div>
@endsection
