{{-- The box on top of an admin copy: what this email was, where it went and what happened to it. --}}
@php
    $row = 'padding:6px 10px;border-bottom:1px solid #e2e8f0;vertical-align:top;';
    $tone = str_starts_with($outcome, 'Sent') ? '#15803d' : '#b91c1c';
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;background:#f8fafc;">
    <tr><td colspan="2" style="padding:8px 10px;background:#17325c;color:#ffffff;font-weight:bold;">Admin copy &middot; <span style="color:#ffffff;">{{ $outcome }}</span></td></tr>
    <tr><td style="{{ $row }}width:130px;color:#64748b;">Email</td><td style="{{ $row }}">{{ $template }}</td></tr>
    <tr><td style="{{ $row }}color:#64748b;">Sent to</td><td style="{{ $row }}">{{ $log->to_name ? $log->to_name . ' ' : '' }}{{ $log->to_email ? '<' . $log->to_email . '>' : '(no address)' }}</td></tr>
    <tr><td style="{{ $row }}color:#64748b;">Subject</td><td style="{{ $row }}">{{ $log->subject }}</td></tr>
    @if ($record)
        <tr><td style="{{ $row }}color:#64748b;">About</td><td style="{{ $row }}">@if ($record['link'])<a href="{{ $record['link'] }}" style="color:#17325c;">{{ $record['label'] }}</a>@else{{ $record['label'] }}@endif</td></tr>
    @endif
    <tr><td style="{{ $row }}color:#64748b;">Sent by</td><td style="{{ $row }}">{{ $log->sender?->name ?? 'The system (automatic)' }}</td></tr>
    <tr><td style="{{ $row }}color:#64748b;">When</td><td style="{{ $row }}">{{ ($log->sent_at ?? $log->updated_at ?? now())->timezone(config('app.timezone'))->format('d M Y, h:i A') }}</td></tr>
    @if ($log->attachment_name)
        <tr><td style="{{ $row }}color:#64748b;">Attachment</td><td style="{{ $row }}">{{ $log->attachment_name }}</td></tr>
    @endif
    <tr><td style="padding:6px 10px;color:#64748b;">Status</td><td style="padding:6px 10px;color:{{ $tone }};font-weight:bold;">{{ $outcome }}@if ($log->error) <span style="font-weight:normal;color:#16202e;">&middot; {{ $log->error }}</span>@endif</td></tr>
</table>
@if ($private)
    <p style="margin:0 0 14px;">This email holds a personal sign-in or password link, so its message is not copied here. Only the person it was sent to can use it.</p>
@elseif (! str_starts_with($outcome, 'Sent'))
    <p style="margin:0 0 14px;">This email did not reach its recipient. Open the Email Log in {{ config('app.name') }} to retry it or to fix the address.</p>
@else
    <p style="margin:0 0 14px;color:#64748b;font-size:12px;">The message below is exactly what the recipient received.</p>
@endif
