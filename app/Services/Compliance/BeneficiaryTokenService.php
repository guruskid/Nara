<?php

namespace App\Services\Compliance;

use App\Models\Beneficiary;
use App\Models\BeneficiaryVerificationToken;
use App\Models\PaymentOrder;
use App\Services\SettingService;
use Illuminate\Support\Str;

final class BeneficiaryTokenService
{
    public function __construct(private readonly SettingService $settings) {}

    /**
     * @return array{token: string, model: BeneficiaryVerificationToken}
     */
    public function issue(Beneficiary $beneficiary, ?PaymentOrder $order = null): array
    {
        BeneficiaryVerificationToken::query()
            ->where('beneficiary_id', $beneficiary->id)
            ->when($order !== null, fn ($query) => $query->where('payment_order_id', $order->id))
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        $token = Str::random(64);

        $model = BeneficiaryVerificationToken::query()->create([
            'beneficiary_id' => $beneficiary->id,
            'payment_order_id' => $order?->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours($this->settings->int('beneficiary_kyc_token_expiry_hours', (int) config('compliance.beneficiary_kyc.token_expiry_hours', 72))),
        ]);

        return ['token' => $token, 'model' => $model];
    }

    public function findUsable(string $token): ?BeneficiaryVerificationToken
    {
        if ($token === '' || strlen($token) > 200) {
            return null;
        }

        $model = BeneficiaryVerificationToken::query()
            ->with(['beneficiary', 'order'])
            ->where('token_hash', hash('sha256', $token))
            ->first();

        return $model !== null && $model->isUsable() ? $model : null;
    }

    public function markUsed(BeneficiaryVerificationToken $token): void
    {
        $token->update(['used_at' => now()]);
    }
}
