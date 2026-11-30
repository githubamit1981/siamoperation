<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Financial statement {{ $s['job']->job_no }}</title>
    <style>
        @page { margin: 22px 24px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #1f2937; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        .sub { color: #6b7280; margin-bottom: 8px; }
        .st-h { font-size: 10px; margin: 12px 0 4px; padding-bottom: 2px; border-bottom: 1px solid #0f2342; color: #0f2342; page-break-after: avoid; }
        .st-table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        .st-table th, .st-table td { padding: 2px 4px; border-bottom: 1px solid #e5e7eb; vertical-align: top; text-align: left; }
        .st-table thead th { background: #f1f5f9; font-size: 7px; text-transform: uppercase; }
        .st-table tfoot th { background: #f8fafc; }
        .st-kv th, .st-summary th { color: #6b7280; font-weight: normal; width: 18%; }
        .r { text-align: right !important; }
        .st-strong { font-weight: bold; }
        .st-neg { color: #b91c1c; }
        .st-muted { color: #6b7280; font-weight: normal; font-size: 7px; }
        .st-warn { background: #fef9c3; border: 1px solid #facc15; padding: 4px 6px; margin: 6px 0; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <h1>Financial statement — {{ $s['job']->job_no }}</h1>
    <div class="sub">{{ $s['job']->customer?->name }} · {{ $s['job']->billingEntity?->name }} · printed {{ now()->format('d M Y, H:i') }} by {{ auth()->user()?->name }} · amounts in ₹</div>
    @include('jobs._statement-body')
</body>
</html>
