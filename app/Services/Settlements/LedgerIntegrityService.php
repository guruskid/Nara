<?php

namespace App\Services\Settlements;

use App\Enums\Currency;
use App\Models\FinancialLedger;

final class LedgerIntegrityService
{
    /**
     * @return array{valid: bool, entries: int, unbalanced_entries: array<int, int>, currencies: array<string, array{debit: int, credit: int}>, imbalanced_currencies: array<int, string>}
     */
    public function verify(): array
    {
        $entries = FinancialLedger::query()->orderBy('id')->get();
        $unbalanced = [];

        foreach ($entries as $entry) {
            if ((int) $entry->debit_minor !== (int) $entry->credit_minor || (int) $entry->debit_minor <= 0) {
                $unbalanced[] = (int) $entry->id;
            }
        }

        $currencies = FinancialLedger::query()
            ->selectRaw('currency, sum(debit_minor) as debit, sum(credit_minor) as credit')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(function (FinancialLedger $row): array {
                $currency = $row->currency instanceof Currency ? $row->currency->value : (string) $row->currency;

                return [$currency => ['debit' => (int) $row->debit, 'credit' => (int) $row->credit]];
            })
            ->all();

        $imbalancedCurrencies = [];

        foreach ($currencies as $currency => $totals) {
            if ($totals['debit'] !== $totals['credit']) {
                $imbalancedCurrencies[] = $currency;
            }
        }

        return [
            'valid' => $unbalanced === [] && $imbalancedCurrencies === [],
            'entries' => $entries->count(),
            'unbalanced_entries' => $unbalanced,
            'currencies' => $currencies,
            'imbalanced_currencies' => $imbalancedCurrencies,
        ];
    }
}
