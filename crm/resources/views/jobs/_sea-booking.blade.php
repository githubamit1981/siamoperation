{{-- Carrier booking of a sea job: booking, cut-offs, load type, freight terms and the B/L numbers. --}}
@php
    $fmt = fn ($d) => $d ? \App\Support\Format::date($d) : null;
    $expired = $job->booking_valid_until && $job->booking_valid_until->lt(today()) && ! app(\App\Services\Jobs\ExportStages::class)->dateOf($job, 'shipped');
    $facts = [
        'Load type' => \App\Models\Job::LOAD_TYPES[$job->load_type] ?? null,
        'Freight terms' => \App\Models\Job::FREIGHT_TERMS[$job->freight_terms] ?? null,
        'Booking no' => $job->booking_no ? $job->booking_no . ($job->booking_on ? ' · ' . $fmt($job->booking_on) : '') : null,
        'Booking valid until' => $fmt($job->booking_valid_until),
        'Equipment' => $job->equipment_requested,
        'Empty pickup depot' => $job->empty_depot,
        'Master B/L no' => $job->mawb_no,
    ];
    if ($job->shipment_type !== 'export') {
        unset($facts['Booking valid until'], $facts['Empty pickup depot']);
    }
@endphp
<div class="card mb-3">
    <div class="card-header">
        <h2><i class="bi bi-journal-check me-1"></i> Carrier booking</h2>
        @can('jobs.edit')
            @unless ($job->isClosed())
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#sea-booking-modal"><i class="bi bi-pencil me-1"></i> Edit booking</button>
            @endunless
        @endcan
    </div>
    <div class="card-body">
        <div class="row g-3">
            @foreach ($facts as $label => $value)
                <div class="col-6 col-md-4 col-xl-3">
                    <div class="text-muted-2" style="font-size: .74rem;">{{ $label }}</div>
                    <div class="fw-650 {{ $label === 'Booking valid until' && $expired ? 'text-danger' : '' }}">
                        {{ $value ?: '—' }}
                        @if ($label === 'Booking valid until' && $expired) <span class="badge-soft badge-red ms-1">Expired</span> @endif
                    </div>
                </div>
            @endforeach
            <div class="col-6 col-md-4 col-xl-3">
                <div class="text-muted-2" style="font-size: .74rem;">House B/L no</div>
                @if ($job->hbl_awb_cn_no)
                    <div class="fw-650 num">{{ $job->hbl_awb_cn_no }}</div>
                @else
                    @can('jobs.edit')
                        @unless ($job->isClosed())
                            <form method="POST" action="{{ route('sea-booking.hbl', $job) }}" onsubmit="return confirm('Issue the next house B/L number of {{ $job->billingEntity?->name ?? 'this company' }}? A number once issued is not reused.');">
                                @csrf
                                <button class="btn btn-sm btn-outline-primary mt-1" type="submit"><i class="bi bi-hash me-1"></i> Issue house B/L no</button>
                            </form>
                        @endunless
                    @else
                        <div class="fw-650">—</div>
                    @endcan
                @endif
            </div>
        </div>

        @if (! empty($seaBooking['cutOffs']))
            <div class="d-flex flex-wrap gap-2 mt-3">
                @foreach ($seaBooking['cutOffs'] as $cut)
                    @php
                        $tone = $cut['cleared'] ? 'green' : ($cut['days'] < 0 ? 'red' : ($cut['days'] <= 2 ? 'amber' : 'blue'));
                        $note = $cut['cleared'] ? 'done' : ($cut['days'] < 0 ? abs($cut['days']) . ' day(s) ago, ' . $cut['waiting'] : ($cut['days'] === 0 ? 'today, ' . $cut['waiting'] : $cut['days'] . ' day(s) left'));
                    @endphp
                    <span class="badge-soft badge-{{ $tone }}" style="font-size: .8rem; padding: .4rem .6rem;">
                        <i class="bi bi-{{ $cut['cleared'] ? 'check-circle' : 'alarm' }} me-1"></i>
                        <strong>{{ $cut['label'] }}</strong> {{ $fmt($cut['on']) }} · {{ $note }}
                    </span>
                @endforeach
            </div>
        @endif
    </div>
</div>

@can('jobs.edit')
    @unless ($job->isClosed())
        <div class="modal fade" id="sea-booking-modal" tabindex="-1" aria-labelledby="sea-booking-title" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <form method="POST" action="{{ route('sea-booking.update', $job) }}" class="modal-content">
                    @csrf @method('PATCH')
                    <div class="modal-header"><h2 class="modal-title fs-5" id="sea-booking-title">Carrier booking</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">
                        @php $d = fn ($f) => old($f, $job->{$f}?->toDateString()); @endphp
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="sb-load">Load type</label>
                                <select id="sb-load" name="load_type" class="form-select">
                                    <option value="">Select</option>
                                    @foreach (\App\Models\Job::LOAD_TYPES as $value => $label)
                                        <option value="{{ $value }}" @selected(old('load_type', $job->load_type) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="sb-terms">Freight terms</label>
                                <select id="sb-terms" name="freight_terms" class="form-select">
                                    <option value="">Select</option>
                                    @foreach (\App\Models\Job::FREIGHT_TERMS as $value => $label)
                                        <option value="{{ $value }}" @selected(old('freight_terms', $job->freight_terms) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4"><label class="form-label" for="sb-mbl">Master B/L no</label><input id="sb-mbl" name="mawb_no" class="form-control" maxlength="60" value="{{ old('mawb_no', $job->mawb_no) }}"></div>
                            <div class="col-md-4"><label class="form-label" for="sb-no">Booking / SO no</label><input id="sb-no" name="booking_no" class="form-control" maxlength="60" value="{{ old('booking_no', $job->booking_no) }}"></div>
                            <div class="col-md-4"><label class="form-label" for="sb-on">Booked on</label><input id="sb-on" type="date" name="booking_on" class="form-control" value="{{ $d('booking_on') }}"></div>
                            <div class="col-md-4"><label class="form-label" for="sb-valid">Booking valid until</label><input id="sb-valid" type="date" name="booking_valid_until" class="form-control" value="{{ $d('booking_valid_until') }}"></div>
                            <div class="col-md-6"><label class="form-label" for="sb-eq">Equipment</label><input id="sb-eq" name="equipment_requested" class="form-control" maxlength="120" placeholder="e.g. 2 x 40HC" value="{{ old('equipment_requested', $job->equipment_requested) }}"></div>
                            <div class="col-md-6"><label class="form-label" for="sb-depot">Empty pickup depot</label><input id="sb-depot" name="empty_depot" class="form-control" maxlength="191" value="{{ old('empty_depot', $job->empty_depot) }}"></div>
                            @if ($job->shipment_type === 'export')
                                <div class="col-12"><h6 class="mb-0 mt-1" style="font-size: .85rem;">Cut-offs given by the carrier</h6></div>
                                <div class="col-md-4"><label class="form-label" for="sb-si">SI cut-off</label><input id="sb-si" type="date" name="si_cut_off_on" class="form-control" value="{{ $d('si_cut_off_on') }}"></div>
                                <div class="col-md-4"><label class="form-label" for="sb-vgm">VGM cut-off</label><input id="sb-vgm" type="date" name="vgm_cut_off_on" class="form-control" value="{{ $d('vgm_cut_off_on') }}"></div>
                                <div class="col-md-4"><label class="form-label" for="sb-gate">Gate / CY cut-off</label><input id="sb-gate" type="date" name="cut_off_on" class="form-control" value="{{ $d('cut_off_on') }}"></div>
                                <div class="col-md-4">
                                    <label class="form-label" for="sb-sisent">Shipping instruction sent on</label>
                                    <input id="sb-sisent" type="date" name="si_sent_on" class="form-control" value="{{ $d('si_sent_on') }}">
                                </div>
                                <div class="col-md-8 form-text d-flex align-items-end">The VGM is filed and the gate-in recorded on Export stages. Each cut-off is alerted on the dashboard 2 days ahead until its step is done.</div>
                            @endif
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
                </form>
            </div>
        </div>
    @endunless
@endcan
