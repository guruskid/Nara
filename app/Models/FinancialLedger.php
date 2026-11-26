<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\LedgerEntryType;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class FinancialLedger extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'financial_ledger';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'entry_type' => LedgerEntryType::class,
            'currency' => Currency::class,
            'debit_minor' => 'integer',
            'credit_minor' => 'integer',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Financial ledger entries are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Financial ledger entries are immutable.');
        });
    }

    public function order()
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }
}
