<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>{{ $subject }}</title></head>
<body style="margin:0;padding:0;background:#eef2f7;font-family:Arial,Helvetica,sans-serif;color:#16202e;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:24px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;">
                    @php
                        // The logo travels inside the message, so it shows even where a mail program blocks images from the web.
                        $logoFile = public_path('images/logo.png');
                        $logo = is_file($logoFile) ? (isset($message) ? $message->embed($logoFile) : asset('images/logo.png')) : null;
                    @endphp
                    <tr>
                        <td style="background:#ffffff;padding:18px 24px;border-bottom:4px solid #17325c;">
                            @if ($logo)
                                <img src="{{ $logo }}" alt="{{ config('app.name') }}" width="150" style="display:block;border:0;outline:none;height:auto;max-width:150px;">
                            @else
                                <span style="color:#17325c;font-size:18px;font-weight:bold;">{{ config('app.name') }}</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;font-size:14px;line-height:1.6;">
                            {{-- An admin copy (AdminCopy) puts its details box above the original message. --}}
                            @isset($preface) {!! $preface !!} @endisset
                            @foreach (trim($body) === '' ? [] : preg_split('/\n\s*\n/', trim($body)) as $paragraph)
                                @if (str_starts_with(trim($paragraph), '<table'))
                                    {!! $paragraph !!}
                                @else
                                    <p style="margin:0 0 14px;">{!! nl2br(e($paragraph)) !!}</p>
                                @endif
                            @endforeach
                        </td>
                    </tr>
                    <tr><td style="padding:14px 24px;background:#f8fafc;color:#64748b;font-size:12px;">This is an automated message from {{ config('app.name') }}. Please do not reply to this address.</td></tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
