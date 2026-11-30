<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Payment settled</title></head>
<body style="margin:0;background:#f8faf7;font-family:Arial,Helvetica,sans-serif;color:#17211d;">
<div style="max-width:560px;margin:0 auto;padding:28px 16px;">
    <div style="background:#064E3B;border-radius:12px;padding:20px;color:#fff;"><h1 style="margin:0;font-size:21px;">Your NARA payment has been settled</h1></div>
    <div style="background:#fff;border:1px solid #e3e8e3;border-radius:12px;margin-top:14px;padding:20px;">
        <p style="margin:0;font-size:14px;line-height:1.7;">Payment request <strong>{{ $order->public_reference }}</strong> has been settled.</p>
        <table style="width:100%;margin-top:14px;font-size:13px;color:#475569;">
            <tr><td style="padding:6px 0;">Amount received</td><td style="text-align:right;font-weight:700;">{{ $order->collectionMoney()->format() }}</td></tr>
            <tr><td style="padding:6px 0;">Commission</td><td style="text-align:right;font-weight:700;">{{ $order->commissionMoney()->format() }}</td></tr>
            <tr><td style="padding:6px 0;">Net settled</td><td style="text-align:right;font-weight:700;">{{ $order->netSettlementMoney()?->format() ?? '—' }}</td></tr>
            <tr><td style="padding:6px 0;">Destination</td><td style="text-align:right;font-weight:700;">{{ $order->beneficiary?->bank_name }} {{ $order->beneficiary?->maskedAccountNumber() }}</td></tr>
            <tr><td style="padding:6px 0;">Settlement date</td><td style="text-align:right;font-weight:700;">{{ $order->settled_at?->toDayDateTimeString() ?? now()->toDayDateTimeString() }}</td></tr>
        </table>
    </div>
    <p style="margin:16px 0 0;font-size:11px;color:#7b8a81;text-align:center;">NARA · {{ config('nara.brand.domain') }}</p>
</div></body></html>
