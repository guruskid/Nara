<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NARA payment receipt</title>
</head>
<body style="margin:0;background:#f8faf7;font-family:Arial,Helvetica,sans-serif;color:#17211d;">
    <div style="max-width:560px;margin:0 auto;padding:32px 16px;">
        <div style="text-align:center;margin-bottom:22px;">
            <div style="display:inline-block;width:44px;height:44px;line-height:44px;border-radius:12px;background:#064E3B;color:#fff;font-size:20px;font-weight:800;">N</div>
            <div style="margin-top:8px;font-size:17px;font-weight:800;letter-spacing:0.22em;color:#064E3B;">NARA</div>
        </div>

        <div style="background:#fff;border:1px solid #e3e8e3;border-radius:18px;padding:26px;">
            <p style="margin:0 0 6px;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.12em;color:#059669;">Payment receipt</p>
            <h1 style="margin:0 0 18px;font-size:22px;color:#064E3B;">{{ $order->paid_at ? 'Payment confirmed' : 'Payment pending' }}</h1>

            <div style="background:#064E3B;border-radius:14px;padding:20px;color:#fff;">
                <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.12em;color:#a7d8c6;">Amount</div>
                <div style="font-size:28px;font-weight:800;margin-top:4px;">{{ $order->collectionMoney()->format() }}</div>
                <div style="margin-top:10px;font-family:monospace;font-size:12px;color:#a7d8c6;">{{ $order->public_reference }}</div>
            </div>

            <table style="width:100%;margin-top:18px;font-size:13px;color:#4b5b53;">
                <tr><td style="padding:6px 0;">Recipient</td><td style="padding:6px 0;text-align:right;font-weight:700;color:#17211d;">{{ $order->creator_name }}</td></tr>
                <tr><td style="padding:6px 0;">Status</td><td style="padding:6px 0;text-align:right;font-weight:700;color:#17211d;">{{ $order->status->label() }}</td></tr>
                <tr><td style="padding:6px 0;">Paid at</td><td style="padding:6px 0;text-align:right;font-weight:700;color:#17211d;">{{ $order->paid_at?->format('j M Y, g:ia') ?? 'Not confirmed yet' }}</td></tr>
                <tr><td style="padding:6px 0;">Request expires</td><td style="padding:6px 0;text-align:right;font-weight:700;color:#17211d;">{{ $order->payment_expires_at->format('j M Y, g:ia') }}</td></tr>
            </table>

            @if($order->paid_at)
                <a href="{{ $order->receiptUrl() }}" style="display:inline-block;margin-top:18px;background:#059669;color:#fff;text-decoration:none;font-size:13px;font-weight:800;padding:11px 18px;border-radius:10px;">View online receipt</a>
            @endif

            <p style="margin:18px 0 0;font-size:11px;line-height:1.7;color:#7b8a81;">This receipt reflects the server-verified status in NARA when it was sent. It is not a bank statement. Never share your banking password, card PIN or OTP.</p>
        </div>

        <p style="margin:18px 0 0;text-align:center;font-size:11px;color:#7b8a81;">NARA · {{ config('nara.brand.domain') }}</p>
    </div>
</body>
</html>
