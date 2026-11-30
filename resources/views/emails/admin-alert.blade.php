<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $alertSubject }}</title>
</head>
<body style="margin:0;background:#f8faf7;font-family:Arial,Helvetica,sans-serif;color:#17211d;">
    <div style="max-width:600px;margin:0 auto;padding:28px 16px;">
        <div style="background:#064E3B;border-radius:12px;padding:18px 20px;color:#fff;">
            <p style="margin:0;font-size:11px;font-weight:700;letter-spacing:0.16em;text-transform:uppercase;color:#a7d8c6;">NARA operations alert</p>
            <h1 style="margin:6px 0 0;font-size:20px;">{{ $alertSubject }}</h1>
        </div>

        <div style="background:#fff;border:1px solid #e3e8e3;border-radius:12px;margin-top:14px;padding:20px;">
            @foreach($lines as $line)
                <p style="margin:0 0 8px;font-size:13px;line-height:1.65;color:#334155;">{{ $line }}</p>
            @endforeach

            <a href="{{ route('admin.dashboard') }}" style="display:inline-block;margin-top:10px;background:#059669;color:#fff;text-decoration:none;font-size:12px;font-weight:700;padding:10px 16px;border-radius:8px;">Open admin console</a>
        </div>

        <p style="margin:16px 0 0;font-size:11px;color:#7b8a81;text-align:center;">NARA · {{ config('nara.brand.domain') }}</p>
    </div>
</body>
</html>
