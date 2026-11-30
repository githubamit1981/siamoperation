@extends('layouts.app')

@section('title', 'Edit ' . $jobVehicle->vehicle_no)

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $jobVehicle->displayVehicleNo() }}</h1>
            <p>On job {{ $job?->job_no }} for {{ $job?->customer?->name }}.</p>
        </div>
        <div class="d-flex gap-2">
            @can('milestones.edit')
                <a href="{{ route('milestones.vehicle', $jobVehicle) }}" class="btn btn-accent">
                    <i class="bi bi-geo-alt me-1"></i> Update milestones
                </a>
            @endcan
            <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back to job
            </a>
        </div>
    </div>

    <form method="POST" action="{{ route('vehicles.update', $jobVehicle) }}" novalidate>
        @csrf
        @method('PUT')
        @include('vehicles._form')

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> Save changes
            </button>
        </div>
    </form>

    {{-- Parking is recorded per vehicle, per yard (F-VEH-07). --}}
    @can('parking.view')
        <div class="card mt-4">
            <div class="card-header">
                <h2>Parking</h2>
                <span class="text-muted-2" style="font-size: .76rem;">Kalitala, CWC and other yards</span>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Yard</th>
                            <th>Vendor</th>
                            <th>Slip no</th>
                            <th>Entry</th>
                            <th>Exit</th>
                            <th class="text-end">Amount</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($jobVehicle->parkingEntries as $entry)
                            <tr>
                                <td>{{ $entry->port?->name ?? '—' }}</td>
                                <td class="text-muted-2" style="font-size: .82rem;">{{ $entry->vendor?->name ?? '—' }}</td>
                                <td class="num">{{ $entry->slip_no ?? '—' }}</td>
                                <td class="num">@shortdate($entry->entry_date)</td>
                                <td class="num">
                                    @if ($entry->exit_date)
                                        @shortdate($entry->exit_date)
                                    @else
                                        <span class="badge-soft badge-amber">Still in</span>
                                    @endif
                                </td>
                                <td class="text-end num fw-650">₹ @money($entry->amount)</td>
                                <td class="text-end">
                                    @can('parking.delete')
                                        <form method="POST" action="{{ route('parking.destroy', $entry) }}"
                                              data-confirm="Remove this parking entry?">
                                            @csrf @method('DELETE')
                                            <button class="icon-btn text-danger" type="submit" aria-label="Remove">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted-2 py-3">
                                    No parking recorded for this vehicle.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @can('parking.create')
                <div class="card-body pt-3">
                    <form method="POST" action="{{ route('parking.store', $jobVehicle) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label" for="pk-port">Yard</label>
                            <select id="pk-port" name="port_id" class="form-select form-select-sm" required>
                                <option value="">Select</option>
                                @foreach ($parkingYards as $yard)
                                    <option value="{{ $yard->id }}">{{ $yard->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="pk-vendor">Parking vendor</label>
                            <select id="pk-vendor" name="vendor_id" class="form-select form-select-sm">
                                <option value="">Not specified</option>
                                @foreach ($parkingVendors as $vendor)
                                    <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label" for="pk-slip">Slip no</label>
                            <input id="pk-slip" type="text" name="slip_no" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label" for="pk-entry">Entry date</label>
                            <input id="pk-entry" type="date" name="entry_date" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label" for="pk-exit">Exit date</label>
                            <input id="pk-exit" type="date" name="exit_date" class="form-control form-control-sm">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="pk-amount">Amount</label>
                            <input id="pk-amount" type="number" step="0.01" min="0" name="amount"
                                   value="0" class="form-control form-control-sm text-end" required>
                        </div>
                        <div class="col-6 col-md-3 d-flex align-items-center pt-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_billable" value="1"
                                       id="pk-billable" checked>
                                <label class="form-check-label" for="pk-billable" style="font-size: .82rem;">
                                    Recoverable from the customer
                                </label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-sm btn-primary w-100">
                                <i class="bi bi-plus-lg me-1"></i> Add parking entry
                            </button>
                        </div>
                    </form>
                </div>
            @endcan
        </div>
    @endcan

    {{-- Kept outside the edit form: a form cannot be nested inside another. --}}
    @can('vehicles.delete')
        <form method="POST" action="{{ route('vehicles.destroy', $jobVehicle) }}" class="mt-4"
              data-confirm="Remove vehicle {{ $jobVehicle->vehicle_no }} from this job?">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-outline-danger">
                <i class="bi bi-trash me-1"></i> Remove vehicle from job
            </button>
        </form>
    @endcan
@endsection

{{-- The "+" add dialogs, outside the page form. --}}
@push('scripts')
    @include('jobs._quick-add', ['quickOnly' => ['vehicle-type', 'transporter', 'location']])
@endpush
