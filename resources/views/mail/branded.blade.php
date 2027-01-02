{{-- Inline styles and tables only, because mail programs drop the rest.
     Directives begin at the margin, or a mail without a list would have their spaces in it. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width">
    <meta name="color-scheme" content="light">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f5f7fa;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f5f7fa;">
    <tr>
        <td align="center" style="padding:40px 16px;font-family:Inter,-apple-system,'Segoe UI',Helvetica,Arial,sans-serif;color:#0f172a;">
            <table role="presentation" width="480" cellpadding="0" cellspacing="0" style="width:480px;max-width:100%;">
                <tr>
                    <td style="padding:0 0 20px;">
                        <table role="presentation" cellpadding="0" cellspacing="0">
                            <tr>
                                {{-- Sent along, because mail programs load nothing from a server unasked. A PNG, because they drop SVG. --}}
                                <td style="padding:0 10px 0 0;"><img src="{{ $message->embed(resource_path('images/mail-mark.png')) }}" width="28" height="28" alt="" style="display:block;"></td>
                                <td style="font-size:20px;line-height:28px;font-weight:600;">Laradar</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:32px;background-color:#ffffff;border:1px solid #e3e8ef;border-radius:10px;">
                        <h1 style="margin:0 0 12px;font-size:20px;line-height:28px;font-weight:600;">{{ $heading }}</h1>
                        <p style="margin:0 0 24px;font-size:14px;line-height:22px;color:#334155;">{{ $paragraph }}</p>
@if ($entries !== [])
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
@foreach ($entries as $entry)
                            <tr>
                                <td style="padding:12px 0;border-top:1px solid #e3e8ef;font-size:12px;line-height:18px;color:#5b6779;word-break:break-word;">
@if ($entry['link'] !== null)
                                    <a href="{{ $entry['link'] }}" style="font-size:14px;line-height:20px;font-weight:600;color:#2563eb;text-decoration:none;">{{ $entry['label'] }}</a>
@else
                                    <span style="font-size:14px;line-height:20px;font-weight:600;color:#0f172a;">{{ $entry['label'] }}</span>
@endif
@if ($entry['message'] !== null)
                                    <br><span style="color:#334155;">{{ $entry['message'] }}</span>
@endif
@if ($entry['text'] !== '')
                                    <br>{{ $entry['text'] }}
@endif
@if ($entry['time'] !== '')
                                    <br>{{ $entry['time'] }}
@endif
                                </td>
                            </tr>
@endforeach
@if ($more !== null)
                            <tr>
                                <td style="padding:12px 0 0;border-top:1px solid #e3e8ef;font-size:12px;line-height:18px;color:#5b6779;">{{ $more }}</td>
                            </tr>
@endif
                        </table>
@endif
@if ($link !== null)
                        <p style="margin:0 0 24px;">
                            <a href="{{ $link }}" style="display:inline-block;padding:10px 18px;background-color:#2563eb;border-radius:8px;color:#ffffff;font-size:14px;font-weight:500;text-decoration:none;">{{ $button }}</a>
                        </p>
                        <p style="margin:0 0 4px;font-size:12px;line-height:18px;color:#5b6779;">If the button does not work, open this address:</p>
                        <p style="margin:0 0 24px;font-size:12px;line-height:18px;word-break:break-all;color:#334155;">{{ $link }}</p>
@endif
                        <p style="margin:0;padding:16px 0 0;border-top:1px solid #e3e8ef;font-size:12px;line-height:18px;color:#5b6779;">{{ $note }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
