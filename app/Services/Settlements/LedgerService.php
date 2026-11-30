<?php

namespace App\Services\Settlements;

use App\Enums\Currency;
use App\Enums\LedgerEntryType;
use App\Models\FinancialLedger;
use App\Models\PaymentOrder;
use App\Models\PaymentRecovery;
use App\Support\Money;

final class LedgerService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        PaymentOrder $order,
        LedgerEntryType $type,
        Money $amount,
        string $debitAccount,
        string $creditAccount,
        string $description,
        string $idempotencyKey,
        array $metadata = [],
    ): FinancialLedger {
        if ($amount->minor <= 0) {
            throw new \InvalidArgumentException('Ledger amount must be positive.');
        }

        if ($debitAccount === '' || $creditAccount === '' || $debitAccount === $creditAccount) {
            throw new \InvalidArgumentException('Ledger entries require two distinct accounts.');
        }

        return FinancialLedger::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'transaction_reference' => $order->public_reference.':'.$type->value,
                'payment_order_id' => $order->id,
                'entry_type' => $type->value,
                'currency' => $amount->currency->value,
                'debit_minor' => $amount->minor,
                'credit_minor' => $amount->minor,
                'debit_account' => $debitAccount,
                'credit_account' => $creditAccount,
                'description' => $description,
                'metadata' => $metadata,
                'created_at' => now(),
            ],
        );
    }

    public function collectionReceived(PaymentOrder $order, Money $amount, string $provider): FinancialLedger
    {
        return $this->record(
            order: $order,
            type: LedgerEntryType::Collection,
            amount: $amount,
            debitAccount: 'provider_clearing:'.$provider,
            creditAccount: 'client_funds_payable',
            description: 'Collection received for '.$order->public_reference,
            idempotencyKey: 'ledger:collection:'.$order->id,
            metadata: ['provider' => $provider],
        );
    }

    public function commissionRecognized(PaymentOrder $order, Money $commission, ?int $ruleId): FinancialLedger
    {
        return $this->record(
            order: $order,
            type: LedgerEntryType::Commission,
            amount: $commission,
            debitAccount: 'client_funds_payable',
            creditAccount: 'commission_revenue',
            description: 'NARA commission for '.$order->public_reference,
            idempotencyKey: 'ledger:commission:'.$order->id,
            metadata: ['commission_rule_id' => $ruleId],
        );
    }

    public function providerFeeRecognized(PaymentOrder $order, Money $fee, string $provider): FinancialLedger
    {
        return $this->record(
            order: $order,
            type: LedgerEntryType::ProviderFee,
            amount: $fee,
            debitAccount: 'provider_fee_expense',
            creditAccount: 'client_funds_payable',
            description: 'Provider fee for '.$order->public_reference,
            idempotencyKey: 'ledger:provider_fee:'.$order->id,
            metadata: ['provider' => $provider],
        );
    }

    public function conversionExecuted(PaymentOrder $order, Money $destinationAmount, string $rate, string $reference): FinancialLedger
    {
        return $this->record(
            order: $order,
            type: LedgerEntryType::Conversion,
            amount: $destinationAmount,
            debitAccount: 'fx_conversion_clearing',
            creditAccount: 'collection_clearing',
            description: 'Currency conversion for '.$order->public_reference,
            idempotencyKey: 'ledger:conversion:'.$order->id,
            metadata: ['executed_rate' => $rate, 'provider_reference' => $reference],
        );
    }

    public function payoutCompleted(PaymentOrder $order, Money $net, string $providerReference): FinancialLedger
    {
        return $this->record(
            order: $order,
            type: LedgerEntryType::Payout,
            amount: $net,
            debitAccount: 'client_funds_payable',
            creditAccount: 'provider_settlement_out',
            description: 'Beneficiary payout completed for '.$order->public_reference,
            idempotencyKey: 'ledger:payout:'.$order->id,
            metadata: ['provider_reference' => $providerReference],
        );
    }

    public function refundProcessed(PaymentOrder $order, Money $amount, string $reference): FinancialLedger
    {
        return $this->record(
            order: $order,
            type: LedgerEntryType::Refund,
            amount: $amount,
            debitAccount: 'refund_expense',
            creditAccount: 'provider_clearing',
            description: 'Refund for '.$order->public_reference,
            idempotencyKey: 'ledger:refund:'.$order->id.':'.substr(hash('sha256', $reference), 0, 12),
            metadata: ['provider_reference' => $reference],
        );
    }

    /**
     * Park an unmatched provider collection in a suspense account until operations resolve it.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function unmatchedCollection(string $provider, string $providerTransactionId, Money $amount, array $metadata = []): FinancialLedger
    {
        if ($amount->minor <= 0) {
            throw new \InvalidArgumentException('Ledger amount must be positive.');
        }

        return FinancialLedger::firstOrCreate(
            ['idempotency_key' => 'ledger:unmatched:'.$provider.':'.$providerTransactionId],
            [
                'transaction_reference' => 'UNMATCHED:'.$provider.':'.$providerTransactionId,
                'payment_order_id' => null,
                'entry_type' => LedgerEntryType::Adjustment->value,
                'currency' => $amount->currency->value,
                'debit_minor' => $amount->minor,
                'credit_minor' => $amount->minor,
                'debit_account' => 'provider_clearing:'.$provider,
                'credit_account' => 'suspense_unmatched_collections',
                'description' => 'Unmatched provider collection held in suspense',
                'metadata' => $metadata,
                'created_at' => now(),
            ],
        );
    }

    /**
     * Release an unmatched collection from suspense once operations resolve it.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function recoveryResolved(PaymentRecovery $recovery, string $creditAccount, array $metadata = []): ?FinancialLedger
    {
        $amountMinor = (int) $recovery->amount_minor;

        if ($amountMinor <= 0 || $recovery->currency === null) {
            return null;
        }

        return FinancialLedger::firstOrCreate(
            ['idempotency_key' => 'ledger:recovery:'.$recovery->id],
            [
                'transaction_reference' => 'RECOVERY:'.$recovery->id,
                'payment_order_id' => $recovery->payment_order_id,
                'entry_type' => LedgerEntryType::Adjustment->value,
                'currency' => $recovery->currency->value,
                'debit_minor' => $amountMinor,
                'credit_minor' => $amountMinor,
                'debit_account' => 'suspense_unmatched_collections',
                'credit_account' => $creditAccount,
                'description' => 'Recovery #'.$recovery->id.' resolved as '.$recovery->status,
                'metadata' => $metadata,
                'created_at' => now(),
            ],
        );
    }

    /**
     * @return array<string, array{debit: int, credit: int}>
     */
    public function totalsByCurrency(): array
    {
        return FinancialLedger::query()
            ->selectRaw('currency, sum(debit_minor) as debit, sum(credit_minor) as credit')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(function (FinancialLedger $row): array {
                $currency = $row->currency instanceof Currency ? $row->currency->value : (string) $row->currency;

                return [$currency => ['debit' => (int) $row->debit, 'credit' => (int) $row->credit]];
            })
            ->all();
    }
}
