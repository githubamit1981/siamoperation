@extends('layouts.app')

@section('title', 'Fleet paperwork expiry')

@section('content')
    <div class="page-head">
        <div>
            <h1>Fleet paperwork expiry</h1>
            <p>Vehicle registration, insurance, fitness, permit and pollution certificates, and driver licences that are expired or about to be.</p>
        </div>
        <a href="{{ route('vehicles.board') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Vehicles</a>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-8 col-md-4">
                    <label class="form-label" for="days">Expiring within</label>
                    <select id="days" name="days" class="form-select" data-autosubmit>
                        @foreach ([15, 30, 60, 90] as $option)
                            <option value="{{ $option }}" @selected($days === $option)>{{ $option }} days</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-8 text-md-end text-muted-2" style="font-size: .85rem;">
                    <strong class="num">{{ $items->count() }}</strong> to renew, <strong class="num text-danger">{{ $expired }}</strong> already expired
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Vehicle / driver</th><th>Document</th><th>Expires</th><th>State</th><th></th></tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td>
                                <span class="fw-650 num">{{ $item['subject'] }}</span>
                                <div class="text-muted-2" style="font-size: .74rem;">{{ $item['kind'] }}</div>
                            </td>
                            <td>{{ $item['document'] }}</td>
                            <td class="num">@shortdate($item['expires'])</td>
                            <td>
                                @if ($item['days_left'] < 0)
                                    <span class="badge-soft badge-red">Expired {{ abs($item['days_left']) }} {{ \Illuminate\Support\Str::plural('day', abs($item['days_left'])) }} ago</span>
                                @else
                                    <span class="badge-soft badge-amber">{{ $item['days_left'] }} {{ \Illuminate\Support\Str::plural('day', $item['days_left']) }} left</span>
                                @endif
                            </td>
                            <td class="text-end">
                                @can('masters_fleet.edit')
                                    <a href="{{ $item['url'] }}" class="icon-btn" aria-label="Update dates"><i class="bi bi-pencil"></i></a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted-2 py-5"><i class="bi bi-shield-check d-block mb-2" style="font-size: 1.6rem;"></i>All paperwork is valid for the next {{ $days }} days.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
