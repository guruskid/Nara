<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NARA organisation invitation</title>
</head>
<body style="margin:0;background:#f8faf7;font-family:Arial,Helvetica,sans-serif;color:#17211d;">
    <div style="max-width:560px;margin:0 auto;padding:28px 16px;">
        <div style="background:#064E3B;border-radius:12px;padding:18px 20px;color:#fff;">
            <p style="margin:0;font-size:11px;font-weight:700;letter-spacing:0.16em;text-transform:uppercase;color:#a7d8c6;">NARA developers</p>
            <h1 style="margin:6px 0 0;font-size:20px;">Join {{ $organisation->name }}</h1>
        </div>

        <div style="background:#fff;border:1px solid #e3e8e3;border-radius:12px;margin-top:14px;padding:20px;">
            <p style="margin:0;font-size:14px;line-height:1.7;">You have been invited to join <strong>{{ $organisation->name }}</strong> as a <strong>{{ $role }}</strong>.</p>
            <p style="margin:10px 0 0;font-size:13px;line-height:1.7;color:#64748b;">Sign in with this email address, then accept the invitation. The link expires in 7 days.</p>
            <a href="{{ $url }}" style="display:inline-block;margin-top:16px;background:#059669;color:#fff;text-decoration:none;font-size:13px;font-weight:700;padding:11px 18px;border-radius:8px;">Accept invitation</a>
        </div>

        <p style="margin:16px 0 0;font-size:11px;color:#7b8a81;text-align:center;">NARA · {{ config('nara.brand.domain') }}</p>
    </div>
</body>
</html>
