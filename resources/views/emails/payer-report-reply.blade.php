<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NARA support reply</title>
</head>
<body style="margin:0;background:#f8faf7;font-family:Arial,Helvetica,sans-serif;color:#17211d;">
    <div style="max-width:560px;margin:0 auto;padding:28px 16px;">
        <div style="background:#064E3B;border-radius:12px;padding:18px 20px;color:#fff;">
            <p style="margin:0;font-size:11px;font-weight:700;letter-spacing:0.16em;text-transform:uppercase;color:#a7d8c6;">NARA support</p>
            <h1 style="margin:6px 0 0;font-size:20px;">Reply to your payment report</h1>
        </div>

        <div style="background:#fff;border:1px solid #e3e8e3;border-radius:12px;margin-top:14px;padding:20px;">
            <p style="margin:0 0 10px;font-size:12px;color:#64748b;">Order {{ $report->order?->public_reference }}</p>
            <p style="margin:0;font-size:14px;line-height:1.7;white-space:pre-line;">{{ $reply }}</p>

            <div style="margin-top:18px;border-top:1px solid #e3e8e3;padding-top:14px;font-size:12px;color:#64748b;">
                <p style="margin:0;"><strong>Your original report:</strong></p>
                <p style="margin:6px 0 0;white-space:pre-line;">{{ $report->message }}</p>
            </div>
        </div>

        <p style="margin:16px 0 0;font-size:11px;color:#7b8a81;text-align:center;">NARA · {{ config('nara.brand.domain') }}</p>
    </div>
</body>
</html>
