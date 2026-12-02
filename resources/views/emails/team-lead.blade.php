{{-- Team notice for an early-access registration, demo request or booked demo (App\Mail\TeamLeadMail). Tables and inline styles for mail apps. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f3f5f9;">
<span style="display:none; max-height:0; overflow:hidden; opacity:0; color:#f3f5f9;">{{ $name }} · {{ $email }}@if(isset($details['I am a'])) · {{ $details['I am a'] }}@endif</span>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f3f5f9;">
    <tr>
        <td align="center" style="padding:32px 12px;">
            <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%; max-width:600px; font-family:Inter,'Segoe UI',Arial,sans-serif;">

                {{-- Brand --}}
                <tr>
                    <td style="padding:0 4px 16px; font-size:22px; font-weight:800; letter-spacing:-0.4px; color:#0f173a;">
                        Resi<span style="color:#e85a0c;">Square</span>
                    </td>
                </tr>

                {{-- Card --}}
                <tr>
                    <td style="background-color:#ffffff; border:1px solid #e3e7ef; border-radius:14px; overflow:hidden;">
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                            <tr><td style="height:5px; line-height:5px; font-size:0; background-color:{{ $accent }};">&nbsp;</td></tr>
                            <tr>
                                <td style="padding:28px 32px 8px;">
                                    <span style="display:inline-block; padding:5px 12px; border-radius:999px; background-color:#fdeee4; color:{{ $accent }}; font-size:12px; font-weight:700; letter-spacing:0.6px; text-transform:uppercase;">{{ $label }}</span>
                                    <h1 style="margin:16px 0 6px; font-size:24px; line-height:1.25; font-weight:800; color:#0f173a;">{{ $heading }}</h1>
                                    <p style="margin:0; font-size:15px; line-height:1.55; color:#5b6573;">{{ $intro }}</p>
                                </td>
                            </tr>

                            {{-- Who --}}
                            <tr>
                                <td style="padding:20px 32px 4px;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f8fafc; border:1px solid #e3e7ef; border-radius:12px;">
                                        <tr>
                                            <td style="padding:18px 20px;">
                                                <p style="margin:0; font-size:19px; font-weight:700; color:#0f173a;">{{ $name }}</p>
                                                <p style="margin:4px 0 0; font-size:14px;"><a href="mailto:{{ $email }}" style="color:#e85a0c; text-decoration:none; font-weight:600;">{{ $email }}</a></p>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>

                            {{-- Details --}}
                            <tr>
                                <td style="padding:16px 32px 0;">
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="font-size:14px;">
                                        @foreach($details as $field => $value)
                                            <tr>
                                                <td width="38%" style="padding:11px 0; border-bottom:1px solid #eef1f5; color:#5b6573; vertical-align:top;">{{ $field }}</td>
                                                <td style="padding:11px 0; border-bottom:1px solid #eef1f5; color:#0f173a; font-weight:600; vertical-align:top;">
                                                    @if($field === 'Phone')
                                                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $value) }}" style="color:#0f173a; text-decoration:none;">{{ $value }}</a>
                                                    @else
                                                        {{ $value }}
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                        <tr>
                                            <td width="38%" style="padding:11px 0; color:#5b6573; vertical-align:top;">Received</td>
                                            <td style="padding:11px 0; color:#0f173a; font-weight:600; vertical-align:top;">{{ $received }}</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>

                            {{-- Message --}}
                            @if(filled($note))
                                <tr>
                                    <td style="padding:18px 32px 0;">
                                        <p style="margin:0 0 8px; font-size:12px; font-weight:700; letter-spacing:0.6px; text-transform:uppercase; color:#5b6573;">Their message</p>
                                        <div style="padding:14px 16px; border-left:3px solid #e85a0c; background-color:#fff7f1; border-radius:0 10px 10px 0; font-size:15px; line-height:1.6; color:#1f2937;">{!! nl2br(e($note)) !!}</div>
                                    </td>
                                </tr>
                            @endif

                            {{-- Action --}}
                            <tr>
                                <td style="padding:26px 32px 30px;">
                                    <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                        <tr>
                                            <td style="border-radius:10px; background-color:#e85a0c;">
                                                <a href="mailto:{{ $email }}?subject={{ rawurlencode($replySubject) }}" style="display:inline-block; padding:13px 26px; font-size:15px; font-weight:700; color:#ffffff; text-decoration:none; border-radius:10px;">Reply to {{ \Illuminate\Support\Str::before($name, ' ') ?: $name }}</a>
                                            </td>
                                        </tr>
                                    </table>
                                    <p style="margin:12px 0 0; font-size:13px; color:#5b6573;">Or just hit reply: this email replies to {{ $email }}.</p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- Footer --}}
                <tr>
                    <td style="padding:18px 4px 0; font-size:12px; line-height:1.6; color:#8a93a3;">
                        Sent by the ResiSquare website.
                        @if($source)<br>From the page: {{ $source }}@endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
