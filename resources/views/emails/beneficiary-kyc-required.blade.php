<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Verify your identity</title></head>
<body style="margin:0;background:#f8faf7;font-family:Arial,Helvetica,sans-serif;color:#17211d;">
<div style="max-width:560px;margin:0 auto;padding:28px 16px;">
    <div style="background:#064E3B;border-radius:12px;padding:20px;color:#fff;">
        <p style="margin:0;font-size:11px;letter-spacing:0.16em;text-transform:uppercase;color:#a7d8c6;">NARA beneficiary verification</p>
        <h1 style="margin:6px 0 0;font-size:21px;">Verify your identity to receive your payment</h1>
    </div>
    <div style="background:#fff;border:1px solid #e3e8e3;border-radius:12px;margin-top:14px;padding:20px;">
        <p style="margin:0;font-size:14px;line-height:1.7;">Hello {{ $name }},</p>
        <p style="margin:10px 0 0;font-size:14px;line-height:1.7;">A payment has been received for your NARA payment request. Identity verification is required before we can settle the funds to your bank account.</p>
        @if(! empty($reason))
            <p style="margin:10px 0 0;font-size:13px;line-height:1.7;color:#92400e;"><strong>Reviewer note:</strong> {{ $reason }}</p>
        @endif
        <a href="{{ $url }}" style="display:inline-block;margin-top:18px;background:#059669;color:#fff;text-decoration:none;font-size:13px;font-weight:700;padding:12px 18px;border-radius:8px;">Verify my identity</a>
        <p style="margin:16px 0 0;font-size:11px;line-height:1.7;color:#64748b;">This link expires. If it has expired, contact support for a new invitation. Never share this link.</p>
    </div>
    <p style="margin:16px 0 0;font-size:11px;color:#7b8a81;text-align:center;">NARA · {{ config('nara.brand.domain') }}</p>
</div></body></html>
