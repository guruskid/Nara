<?php

namespace App\Services\Beneficiaries;

use App\Enums\Currency;
use App\Enums\VerificationStatus;
use App\Models\Bank;
use App\Models\Beneficiary;
use App\Services\Payments\DTO\BankVerificationRequest;
use App\Services\Payments\PaymentProviderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BeneficiaryService
{
    public function __construct(
        private readonly PaymentProviderManager $providers,
    ) {}

    /**
     * @param array{bank_code: string, bank_name: string, account_number: string, country?: string} $details
     */
    public function verifyAndStore(array $details, Currency $currency = Currency::NGN): Beneficiary
    {
        $accountNumber = preg_replace('/\D+/', '', $details['account_number']) ?: '';
        $country = strtoupper($details['country'] ?? 'NG');

        if (strlen($accountNumber) !== 10) {
            throw ValidationException::withMessages([
                'account_number' => 'Enter a valid 10-digit Nigerian bank account number.',
            ]);
        }

        $bank = Bank::query()
            ->where('code', $details['bank_code'])
            ->where('country', $country)
            ->first();

        if ($bank === null) {
            throw ValidationException::withMessages([
                'bank_code' => 'Select a supported bank from the list.',
            ]);
        }

        $provider = $this->providers->forBankVerification();

        $result = $provider->verifyBankAccount(new BankVerificationRequest(
            bankCode: $bank->code,
            bankName: $bank->name,
            accountNumber: $accountNumber,
            currency: $currency,
            country: $country,
        ));

        if (! $result->verified || blank($result->accountName)) {
            throw ValidationException::withMessages([
                'account_number' => $result->message ?: 'We could not verify this bank account. Check the details and try again.',
            ]);
        }

        $hash = hash('sha256', $country.'|'.$bank->code.'|'.$accountNumber.'|'.$currency->value);

        return DB::transaction(function () use ($bank, $accountNumber, $country, $currency, $result, $provider, $hash): Beneficiary {
            $beneficiary = Beneficiary::query()
                ->where('account_number_hash', $hash)
                ->lockForUpdate()
                ->first();

            $payload = [
                'bank_name' => $bank->name,
                'bank_code' => $bank->code,
                'account_number_encrypted' => $accountNumber,
                'account_number_hash' => $hash,
                'account_number_last4' => substr($accountNumber, -4),
                'account_name' => $result->accountName,
                'country' => $country,
                'currency' => $currency->value,
                'verification_status' => VerificationStatus::Verified->value,
                'verification_provider' => $provider->slug(),
                'verification_reference' => $result->providerReference,
                'verified_at' => now(),
                'metadata' => ['provider_response' => $result->raw],
            ];

            if ($beneficiary !== null) {
                $beneficiary->update($payload);

                return $beneficiary;
            }

            return Beneficiary::create($payload);
        });
    }
}
