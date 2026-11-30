@extends('layouts.customer-auth')

@section('title', 'Track shipment ' . $job->job_no)

@section('width', '1100px')

{{-- A shared tracking link: the movement of one shipment, nothing else from the customer's account. --}}
@section('content')
    <div class="cp-eyebrow"><i class="bi bi-geo-alt"></i> Shipment tracking</div>
    <p class="cp-subtitle mb-3">Live status of this shipment with {{ \App\Models\BillingEntity::where('is_active', true)->value('name') ?? 'Example Logistics' }}. This page was shared with you and stops working after a few days.</p>
    <style>.cp-card__body .card { border: 1px solid #dfe8ed; border-radius: 14px; } .pp-chip { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px; font-size: .72rem; font-weight: 600; }
        .pp-chip--teal { background: #e4f3f5; color: #0a5f67; } .pp-chip--red { background: #fbe4e1; color: #a5352a; } .pp-chip--green { background: #e1f4ea; color: #16774a; }
        .pp-progress { height: 8px; border-radius: 999px; background: #e5edf1; overflow: hidden; } .pp-progress > span { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, #0e7c86, #19a3ad); }
        .pp-progress.is-late > span { background: linear-gradient(90deg, #f28c28, #d14b3d); } .pp-progress.is-done > span { background: #1f9d63; }</style>
    @include('portal.customer._tracking-body', ['job' => $job, 'public' => true])
@endsection
