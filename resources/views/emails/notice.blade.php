{{-- Email clients ignore stylesheets and modern layout, so this uses tables and inline styles and no images. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f6fb;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#152845;">
    {{-- Preview line shown beside the subject in the inbox. --}}
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $body !== '' ? $body : $heading }}</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f3f6fb;">
        <tr>
            <td align="center" style="padding:12px 8px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:480px;background-color:#ffffff;border:1px solid #dbe3ef;border-radius:10px;">
                    <tr>
                        <td style="background-color:#152845;padding:10px 14px;border-radius:9px 9px 0 0;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td width="30" height="30" align="center" style="background-color:#2455c3;border-radius:6px;color:#ffffff;font-size:13px;font-weight:700;">VP</td>
                                    <td style="padding-left:10px;">
                                        <div style="color:#ffffff;font-size:14px;font-weight:600;line-height:18px;">{{ $company }}</div>
                                        <div style="color:#aab8d0;font-size:11px;line-height:14px;">Stores Management System</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:12px 14px 0 14px;">
                            <span style="display:inline-block;padding:2px 8px;border-radius:999px;background-color:{{ $tint }};color:{{ $accent }};font-size:11px;font-weight:600;">{{ $label }}</span>
                            <h1 style="margin:8px 0 0 0;font-size:17px;line-height:23px;font-weight:600;color:#152845;">{{ $heading }}</h1>
                            @if ($body !== '' && ! $facts)
                                <p style="margin:4px 0 0 0;font-size:13px;line-height:19px;color:#46566f;">{{ $body }}</p>
                            @endif
                        </td>
                    </tr>
                    @if ($facts)
                        <tr>
                            <td style="padding:10px 14px 0 14px;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #dbe3ef;border-radius:8px;">
                                    @foreach ($facts as $name => $value)
                                        <tr>
                                            <td width="40%" valign="top" style="padding:5px 10px;font-size:13px;color:#5b6b86;{{ $loop->last ? '' : 'border-bottom:1px solid #e8eef6;' }}">{{ $name }}</td>
                                            <td valign="top" style="padding:5px 10px;font-size:13px;font-weight:600;color:#152845;{{ $loop->last ? '' : 'border-bottom:1px solid #e8eef6;' }}">{{ $value }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    @endif
                    <tr>
                        <td style="padding:12px 14px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="background-color:#1e40af;border-radius:6px;">
                                        <a href="{{ $link }}" style="display:inline-block;padding:8px 16px;font-size:13px;font-weight:600;color:#ffffff;text-decoration:none;">Open in Vasavi SMS</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:8px 14px 10px 14px;border-top:1px solid #e8eef6;font-size:11px;line-height:15px;color:#5b6b86;">
                            Automated message. Please don't reply.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
