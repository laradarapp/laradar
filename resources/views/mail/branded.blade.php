{{-- Inline styles and tables only, because mail programs drop the rest. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background-color:#eef2f4;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#eef2f4;">
    <tr>
        <td align="center" style="padding:40px 16px;font-family:'IBM Plex Sans',Helvetica,Arial,sans-serif;color:#0f2230;">
            <table role="presentation" width="480" cellpadding="0" cellspacing="0" style="width:480px;max-width:100%;">
                <tr>
                    <td style="padding:0 0 20px;font-size:18px;font-weight:600;">Laradar</td>
                </tr>
                <tr>
                    <td style="padding:32px;background-color:#ffffff;border:1px solid #d8e0e5;border-radius:8px;">
                        <h1 style="margin:0 0 12px;font-size:20px;line-height:28px;font-weight:600;">{{ $heading }}</h1>
                        <p style="margin:0 0 24px;font-size:14px;line-height:22px;color:#33485a;">{{ $paragraph }}</p>
                        <p style="margin:0 0 24px;">
                            <a href="{{ $link }}" style="display:inline-block;padding:10px 18px;background-color:#087489;border-radius:6px;color:#ffffff;font-size:14px;font-weight:500;text-decoration:none;">{{ $button }}</a>
                        </p>
                        <p style="margin:0 0 4px;font-size:12px;line-height:18px;color:#5a6e7d;">If the button does not work, open this address:</p>
                        <p style="margin:0 0 24px;font-size:12px;line-height:18px;word-break:break-all;color:#33485a;">{{ $link }}</p>
                        <p style="margin:0;padding:16px 0 0;border-top:1px solid #d8e0e5;font-size:12px;line-height:18px;color:#5a6e7d;">{{ $note }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
