<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Document') &middot; {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/logo.png') }}">
    @empty($pdf)
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @endempty
    <style>
        /* Self-contained so the printed sheet never depends on the app theme. */
        :root { --ink: #16202e; --muted: #64748b; --line: #cbd5e1; --navy: #17325c; --red: #d3242b; }

        * { box-sizing: border-box; }

        body {
            font-family: Inter, -apple-system, 'Segoe UI', Roboto, sans-serif;
            color: var(--ink);
            background: #eef2f7;
            margin: 0;
            font-size: 12px;
            line-height: 1.45;
        }

        .sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 16px auto;
            padding: 14mm 14mm 18mm;
            background: #fff;
            box-shadow: 0 2px 14px rgba(15, 35, 66, .14);
        }

        .doc-head { display: flex; justify-content: space-between; gap: 24px; border-bottom: 2px solid var(--navy); padding-bottom: 12px; }
        .doc-head img { height: 46px; }
        .entity-name { font-size: 15px; font-weight: 700; color: var(--navy); }
        .entity-meta { color: var(--muted); font-size: 10.5px; line-height: 1.6; max-width: 72mm; }

        .doc-title { text-align: right; }
        .doc-title h1 { margin: 0 0 4px; font-size: 19px; letter-spacing: .04em; text-transform: uppercase; color: var(--navy); }
        .doc-title .num { font-size: 13px; font-weight: 700; }
        .doc-title .meta { color: var(--muted); font-size: 10.5px; }

        .parties { display: flex; gap: 18px; margin: 14px 0; }
        .party { flex: 1; border: 1px solid var(--line); border-radius: 5px; padding: 9px 11px; }
        .party h3 { margin: 0 0 5px; font-size: 9.5px; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); }
        .party .name { font-weight: 700; }
        .party div { font-size: 10.5px; }

        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { background: #f1f5f9; font-size: 9.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
        th, td { border: 1px solid var(--line); padding: 6px 8px; text-align: left; vertical-align: top; }
        .r { text-align: right; }
        .c { text-align: center; }
        .num { font-variant-numeric: tabular-nums; }
        tfoot td { font-weight: 700; background: #f8fafc; }

        .totals { margin-top: 10px; margin-left: auto; width: 82mm; }
        .totals td { border: 0; padding: 3px 8px; }
        .totals tr.grand td { border-top: 2px solid var(--navy); font-size: 13.5px; font-weight: 700; padding-top: 7px; }

        .note { margin-top: 12px; border-left: 3px solid var(--red); padding: 7px 11px; background: #fdf2f2; font-size: 10.5px; }
        .terms { margin-top: 14px; font-size: 10.5px; white-space: pre-wrap; }
        .terms h3, .bank h3 { font-size: 9.5px; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); margin: 0 0 4px; }
        .bank { margin-top: 12px; font-size: 10.5px; }

        .sign { margin-top: 26px; display: flex; justify-content: space-between; align-items: flex-end; }
        .sign .for { font-weight: 700; }
        .sign .line { border-top: 1px solid var(--line); width: 58mm; text-align: center; padding-top: 4px; color: var(--muted); font-size: 10px; }

        .foot { margin-top: 18px; border-top: 1px solid var(--line); padding-top: 7px; color: var(--muted); font-size: 9.5px; text-align: center; }

        .toolbar { width: 210mm; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .toolbar button, .toolbar a {
            font: inherit; font-size: 12px; font-weight: 600; padding: 7px 14px; border-radius: 7px;
            border: 1px solid var(--line); background: #fff; color: var(--ink); cursor: pointer; text-decoration: none;
        }
        .toolbar button { background: var(--navy); color: #fff; border-color: var(--navy); }

        @media print {
            body { background: #fff; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
            .toolbar { display: none; }
            @page { size: A4; margin: 12mm; }
        }

        @if (! empty($pdf))
        /* dompdf has no flexbox, so the same blocks are laid out as tables. */
        body { font-family: DejaVu Sans, Arial, sans-serif; background: #fff; font-size: 10px; }
        .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
        .toolbar { display: none; }
        .doc-head, .parties, .sign { display: table; width: 100%; }
        .doc-head > div, .sign > div { display: table-cell; vertical-align: top; }
        .doc-head > .doc-title { text-align: right; width: 42%; }
        .parties { border-spacing: 12px 0; margin-left: -12px; margin-right: -12px; width: calc(100% + 24px); }
        .party { display: table-cell; width: 50%; }
        .sign > .line { display: table-cell; }
        th, td { padding: 5px 5px; }
        th { letter-spacing: 0; }
        @page { size: A4; margin: 12mm; }
        @endif

        @media (max-width: 230mm) {
            .sheet, .toolbar { width: auto; max-width: 100%; }
            .sheet { padding: 16px; }
            .parties { flex-direction: column; gap: 10px; }
        }
    </style>
</head>
<body>
@if (empty($pdf) && empty($public))
<div class="toolbar">
    <a href="{{ url()->previous() }}">Back</a>
    <button onclick="window.print()" type="button">Print</button>
</div>
@endif

<div class="sheet">
    @yield('document')
</div>
</body>
</html>
