<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;background:#f8faf7;font-family:'Manrope',Arial,Helvetica,sans-serif;color:#17211d;">
    <div style="max-width:600px;margin:0 auto;padding:32px 16px;">
        <div style="text-align:center;margin-bottom:24px;">
            <div style="display:inline-block;width:44px;height:44px;line-height:44px;border-radius:12px;background:#064E3B;color:#ffffff;font-size:20px;font-weight:800;">N</div>
            <div style="margin-top:8px;font-size:17px;font-weight:800;letter-spacing:0.22em;color:#064E3B;">NARA</div>
        </div>

        <div style="background:#ffffff;border:1px solid #e3e8e3;border-radius:18px;padding:28px;">
            <p style="margin:0 0 8px;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.12em;color:#059669;">{{ $subject }}</p>

            @switch($template)
                @case('order_created')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#064E3B;">Your payment request is ready</h1>
                    <p style="margin:0 0 18px;font-size:14px;line-height:1.65;color:#4b5b53;">Hi {{ $order->creator_name }}, share the collection account below with your payer. The request expires on {{ $order->payment_expires_at->format('j M Y, g:ia') }}.</p>
                    <div style="background:#064E3B;border-radius:14px;padding:20px;color:#ffffff;">
                        <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.12em;color:#a7d8c6;">Amount requested</div>
                        <div style="font-size:27px;font-weight:800;margin-top:4px;">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</div>
                        <div style="margin-top:14px;font-size:12px;color:#a7d8c6;">{{ $data['bank_name'] ?? '' }}</div>
                        <div style="font-size:20px;font-weight:800;letter-spacing:0.08em;margin-top:2px;">{{ $data['account_number'] ?? '' }}</div>
                    </div>
                    <p style="margin:18px 0 0;font-size:13px;line-height:1.65;color:#4b5b53;">Share the secure payment page:</p>
                    <a href="{{ $data['pay_url'] ?? $order->payUrl() }}" style="display:inline-block;margin-top:8px;background:#059669;color:#ffffff;text-decoration:none;font-size:13px;font-weight:800;padding:11px 18px;border-radius:10px;">Open payment page</a>
                    @break

                @case('payment_received')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#064E3B;">Payment received</h1>
                    <p style="margin:0 0 18px;font-size:14px;line-height:1.65;color:#4b5b53;">We verified {{ $data['amount'] ?? $order->collectionMoney()->format() }} for your payment request. Settlement is being processed automatically.</p>
                    <a href="{{ $order->payUrl() }}" style="display:inline-block;background:#064E3B;color:#ffffff;text-decoration:none;font-size:13px;font-weight:800;padding:11px 18px;border-radius:10px;">View status</a>
                    @break

                @case('payment_mismatch')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#92400e;">This payment needs review</h1>
                    <p style="margin:0 0 12px;font-size:14px;line-height:1.65;color:#4b5b53;">A provider event for {{ $order->public_reference }} did not match the request exactly. No automatic settlement has been started.</p>
                    <ul style="font-size:13px;line-height:1.7;color:#4b5b53;padding-left:18px;">
                        <li>Expected: {{ $data['expected'] ?? $order->collectionMoney()->format() }}</li>
                        <li>Received: {{ $data['received'] ?? 'See order' }}</li>
                    </ul>
                    <p style="font-size:13px;line-height:1.65;color:#4b5b53;">Our team will compare the provider transaction and contact you. Do not send another transfer in the meantime.</p>
                    @break

                @case('order_expiring')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#064E3B;">Your payment request expires soon</h1>
                    <p style="margin:0;font-size:14px;line-height:1.65;color:#4b5b53;">Payment request {{ $order->public_reference }} expires at {{ $data['expires_at'] ?? $order->payment_expires_at->format('j M Y, g:ia') }}. Ask your payer to send before the deadline.</p>
                    <p style="margin:12px 0 0;font-size:13px;line-height:1.65;color:#4b5b53;">If the transfer arrives after expiry, NARA records it for review rather than discarding it.</p>
                    @break

                @case('order_expired')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#064E3B;">Your request expired</h1>
                    <p style="margin:0;font-size:14px;line-height:1.65;color:#4b5b53;">Payment request {{ $order->public_reference }} closed without a confirmed payment. You can create a new request at any time. If a payer transferred after expiry, contact support with the bank reference.</p>
                    @break

                @case('order_expired_keep_alive')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#064E3B;">Your request expired</h1>
                    <p style="margin:0 0 14px;font-size:14px;line-height:1.65;color:#4b5b53;">Payment request {{ $order->public_reference }} closed without a confirmed payment on {{ $order->payment_expires_at->format('j M Y, g:ia') }}.</p>
                    <p style="margin:0 0 18px;font-size:14px;line-height:1.65;color:#4b5b53;">Still need to collect? Approve the request and choose how long to keep it alive. We will issue a fresh temporary account because the old account number is permanently closed and can never be reused.</p>
                    <a href="{{ $data['keep_alive_url'] ?? $order->keepAliveUrl() }}" style="display:inline-block;background:#059669;color:#ffffff;text-decoration:none;font-size:14px;font-weight:800;padding:13px 22px;border-radius:10px;">Approve and keep alive</a>
                    <p style="margin:18px 0 0;font-size:13px;line-height:1.65;color:#4b5b53;">If you take no action within {{ (isset($data['grace_minutes']) && $data['grace_minutes'] < 1440) ? $data['grace_minutes'].' minutes' : (($data['grace_days'] ?? 7).' days') }}, the request is archived and the account stays closed. If a payer already transferred after expiry, contact support with the bank reference — we record late payments for review instead of discarding them.</p>
                    @break

                @case('order_kept_alive')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#064E3B;">Your request is active again</h1>
                    <p style="margin:0 0 14px;font-size:14px;line-height:1.65;color:#4b5b53;">Payment request {{ $order->public_reference }} has been kept alive for {{ $data['hours'] ?? '' }} hours. The new expiry is {{ $data['expires_at'] ?? $order->payment_expires_at->format('j M Y, g:ia') }}.</p>
                    <div style="background:#064E3B;border-radius:14px;padding:20px;color:#ffffff;">
                        <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.12em;color:#a7d8c6;">Temporary receiving account (unchanged)</div>
                        <div style="margin-top:14px;font-size:12px;color:#a7d8c6;">{{ $data['bank_name'] ?? '' }}</div>
                        <div style="font-size:20px;font-weight:800;letter-spacing:0.08em;margin-top:2px;">{{ $data['account_number'] ?? '' }}</div>
                        <div style="margin-top:6px;font-size:12px;color:#a7d8c6;">{{ $data['account_name'] ?? '' }}</div>
                    </div>
                    <p style="margin:18px 0 0;font-size:13px;line-height:1.65;color:#4b5b53;">The same account number remains valid until {{ $data['expires_at'] ?? '' }}. No new account was issued.</p>
                    @break

                @case('settlement_initiated')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#064E3B;">Your payout has been sent</h1>
                    <p style="margin:0 0 16px;font-size:14px;line-height:1.65;color:#4b5b53;">NARA has initiated {{ $data['amount'] ?? '' }} to your verified bank account for {{ $order->public_reference }}. We will send another email when the provider confirms settlement.</p>
                    <div style="background:#ecfdf5;border-radius:12px;padding:16px;font-size:13px;line-height:1.7;color:#064E3B;">
                        <div><strong>Bank:</strong> {{ $data['bank'] ?? $order->beneficiary->maskedAccountNumber() }}</div>
                        <div><strong>Payout reference:</strong> {{ $data['payout_reference'] ?? '' }}</div>
                    </div>
                    @break

                @case('settlement_successful')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#064E3B;">Your payout is complete</h1>
                    <p style="margin:0 0 16px;font-size:14px;line-height:1.65;color:#4b5b53;">{{ $data['amount'] ?? '' }} has been confirmed as paid to your bank account.</p>
                    <div style="background:#ecfdf5;border-radius:12px;padding:16px;font-size:13px;line-height:1.7;color:#064E3B;">
                        <div><strong>Order:</strong> {{ $order->public_reference }}</div>
                        <div><strong>Bank:</strong> {{ $data['bank'] ?? $order->beneficiary->maskedAccountNumber() }}</div>
                        <div><strong>Payout reference:</strong> {{ $data['payout_reference'] ?? '' }}</div>
                    </div>
                    @break

                @case('settlement_failed')
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#991b1b;">Your payout needs attention</h1>
                    <p style="margin:0;font-size:14px;line-height:1.65;color:#4b5b53;">The provider did not confirm the payout for {{ $order->public_reference }}. Your funds are not lost. NARA will not retry blindly; our finance team will verify the provider status and contact you.</p>
                    @break

                @default
                    <h1 style="margin:0 0 12px;font-size:23px;line-height:1.25;color:#064E3B;">Update on your payment request</h1>
                    <p style="margin:0;font-size:14px;line-height:1.65;color:#4b5b53;">There is an update on {{ $order->public_reference }}. Open your payment page for the verified status.</p>
            @endswitch

            <table style="width:100%;margin-top:24px;border-top:1px solid #e3e8e3;padding-top:16px;font-size:12px;color:#64746b;">
                <tr><td style="padding-top:12px;">Order reference</td><td style="padding-top:12px;text-align:right;font-weight:700;color:#17211d;">{{ $order->public_reference }}</td></tr>
                <tr><td style="padding-top:6px;">Collection</td><td style="padding-top:6px;text-align:right;font-weight:700;color:#17211d;">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</td></tr>
                <tr><td style="padding-top:6px;">Settlement</td><td style="padding-top:6px;text-align:right;font-weight:700;color:#17211d;">{{ $order->netSettlementMoney()?->format() ?? 'Pending' }}</td></tr>
            </table>
        </div>

        <p style="margin:20px 0 0;text-align:center;font-size:11px;line-height:1.7;color:#7b8a81;">
            NARA is a payment technology platform, not a bank. Never share your banking password, card PIN or OTP.<br>
            Need help? <a href="mailto:{{ config('nara.brand.support_email') }}" style="color:#064E3B;font-weight:700;">{{ config('nara.brand.support_email') }}</a>
        </p>
    </div>
</body>
</html>
