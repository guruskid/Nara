<?php

namespace App\Services\Settlements;

use App\Enums\Currency;
use App\Enums\LedgerEntryType;
use App\Models\FinancialLedger;
use App\Models\PaymentOrder;
use App\Support\Money;

final class LedgerService
{
    /**
     * @param array<string, mixed> $metadata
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
     * @return array<string, array{debit: int, credit: int}>
     */
    public function totalsByCurrency(): array
    {
        return FinancialLedger::query()
            ->selectRaw('currency, sum(debit_minor) as debit, sum(credit_minor) as credit')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (string) $row->currency => ['debit' => (int) $row->debit, 'credit' => (int) $row->credit],
            ])
            ->all();
    }
}
