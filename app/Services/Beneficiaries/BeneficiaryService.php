<?php

namespace App\Services\Beneficiaries;

use App\Enums\Currency;
use App\Enums\VerificationStatus;
use App\Models\Bank;
use App\Models\Beneficiary;
use App\Models\BeneficiaryBankAccount;
use App\Services\Payments\DTO\BankVerificationRequest;
use App\Services\Payments\DTO\BankVerificationResult;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Risk\EmailDomainIntelligenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BeneficiaryService
{
    public function __construct(
        private readonly PaymentProviderManager $providers,
        private readonly EmailDomainIntelligenceService $emailIntelligence,
    ) {}

    /**
     * Verify an account without storing it. Used by the inline bank checker.
     *
     * @return array{bank: Bank, account_number: string, account_name: string, provider: string, provider_reference: ?string, raw: array<string, mixed>}
     */
    public function verifyDetails(string $bankCode, string $accountNumber, Currency $currency = Currency::NGN, string $country = 'NG'): array
    {
        $accountNumber = preg_replace('/\D+/', '', $accountNumber) ?: '';
        $country = strtoupper($country);

        if (strlen($accountNumber) !== 10) {
            throw ValidationException::withMessages([
                'account_number' => 'Enter a valid 10-digit Nigerian bank account number.',
            ]);
        }

        $bank = Bank::query()
            ->where('code', $bankCode)
            ->where('country', $country)
            ->where('active', true)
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

        return [
            'bank' => $bank,
            'account_number' => $accountNumber,
            'account_name' => $result->accountName,
            'provider' => $provider->slug(),
            'provider_reference' => $result->providerReference,
            'raw' => $result->raw,
        ];
    }

    /**
     * @param  array{bank_code: string, bank_name: string, account_number: string, country?: string}  $details
     */
    public function verifyAndStore(array $details, Currency $currency = Currency::NGN, ?string $email = null, ?string $creatorName = null, ?string $phone = null): Beneficiary
    {
        if ($email !== null && $this->emailIntelligence->isDisposableEmail($email)) {
            throw ValidationException::withMessages([
                'creator_email' => 'Temporary or disposable email addresses are not allowed. Please use a permanent email address.',
            ]);
        }

        $verified = $this->verifyDetails(
            bankCode: $details['bank_code'],
            accountNumber: $details['account_number'],
            currency: $currency,
            country: $details['country'] ?? 'NG',
        );

        $bank = $verified['bank'];
        $accountNumber = $verified['account_number'];
        $country = strtoupper($details['country'] ?? 'NG');
        $hash = hash('sha256', $country.'|'.$bank->code.'|'.$accountNumber.'|'.$currency->value);

        return DB::transaction(function () use ($bank, $accountNumber, $country, $currency, $verified, $hash, $email, $creatorName, $phone): Beneficiary {
            $beneficiary = Beneficiary::query()
                ->where('account_number_hash', $hash)
                ->lockForUpdate()
                ->first();

            $email = filled($email) ? mb_strtolower(trim((string) $email)) : null;
            $emailHash = $email !== null ? hash('sha256', $email) : null;
            $phoneHash = filled($phone) ? hash('sha256', preg_replace('/\D+/', '', (string) $phone)) : null;
            $fullName = $verified['account_name'] ?: $creatorName;

            if ($beneficiary !== null) {
                $beneficiary->update([
                    'bank_name' => $bank->name,
                    'bank_code' => $bank->code,
                    'account_number_encrypted' => $accountNumber,
                    'account_number_last4' => substr($accountNumber, -4),
                    'account_name' => $verified['account_name'],
                    'country' => $country,
                    'currency' => $currency->value,
                    'verification_status' => VerificationStatus::Verified->value,
                    'verification_provider' => $verified['provider'],
                    'verification_reference' => $verified['provider_reference'],
                    'verified_at' => now(),
                    'beneficiary_uuid' => $beneficiary->beneficiary_uuid ?: (string) Str::uuid(),
                    'full_name' => $beneficiary->full_name ?: $fullName,
                    'email_encrypted' => $beneficiary->email_encrypted ?: $email,
                    'email_hash' => $beneficiary->email_hash ?: $emailHash,
                    'phone_encrypted' => $beneficiary->phone_encrypted ?: $phone,
                    'phone_hash' => $beneficiary->phone_hash ?: $phoneHash,
                    'metadata' => ['provider_response' => $verified['raw']],
                ]);
            } else {
                $reusable = null;

                if ($emailHash !== null) {
                    $reusable = Beneficiary::query()
                        ->where('email_hash', $emailHash)
                        ->where('full_name', $fullName)
                        ->where('kyc_status', 'verified')
                        ->where('status', 'active')
                        ->lockForUpdate()
                        ->first();
                }

                $isNewProfile = $reusable === null;

                $beneficiary = Beneficiary::create([
                    'beneficiary_uuid' => $reusable?->beneficiary_uuid ?: (string) Str::uuid(),
                    'bank_name' => $bank->name,
                    'bank_code' => $bank->code,
                    'account_number_encrypted' => $accountNumber,
                    'account_number_hash' => $hash,
                    'account_number_last4' => substr($accountNumber, -4),
                    'account_name' => $verified['account_name'],
                    'full_name' => $fullName,
                    'email_encrypted' => $email,
                    'email_hash' => $emailHash,
                    'phone_encrypted' => $phone,
                    'phone_hash' => $phoneHash,
                    'country' => $country,
                    'currency' => $currency->value,
                    'verification_status' => VerificationStatus::Verified->value,
                    'verification_provider' => $verified['provider'],
                    'verification_reference' => $verified['provider_reference'],
                    'verified_at' => now(),
                    'beneficiary_type' => 'individual',
                    'kyc_status' => $isNewProfile ? 'unverified' : 'pending',
                    'status' => 'active',
                    'metadata' => ['provider_response' => $verified['raw']],
                ]);
            }

            $account = BeneficiaryBankAccount::query()->firstOrCreate(
                [
                    'beneficiary_id' => $beneficiary->id,
                    'account_number_hash' => $hash,
                    'bank_code' => $bank->code,
                ],
                [
                    'bank_name' => $bank->name,
                    'account_number_encrypted' => $accountNumber,
                    'account_number_last4' => substr($accountNumber, -4),
                    'account_name' => $verified['account_name'],
                    'verification_status' => VerificationStatus::Verified->value,
                    'provider_reference' => $verified['provider_reference'],
                    'is_primary' => ! $beneficiary->bankAccounts()->where('is_primary', true)->exists(),
                    'verified_at' => now(),
                ],
            );

            $account->update([
                'bank_name' => $bank->name,
                'account_name' => $verified['account_name'],
                'verification_status' => VerificationStatus::Verified->value,
                'provider_reference' => $verified['provider_reference'],
                'verified_at' => now(),
            ]);

            return $beneficiary;
        });
    }

    public function resolveResult(Bank $bank, string $accountNumber, Currency $currency = Currency::NGN): BankVerificationResult
    {
        $provider = $this->providers->forBankVerification();

        return $provider->verifyBankAccount(new BankVerificationRequest(
            bankCode: $bank->code,
            bankName: $bank->name,
            accountNumber: $accountNumber,
            currency: $currency,
        ));
    }
}
