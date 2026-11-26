<?php

namespace App\Models;

use App\Enums\CollectionStatus;
use App\Enums\Currency;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Collection extends Model
{
    protected $guarded = [];

    protected $hidden = ['raw_payload'];

    protected function casts(): array
    {
        return [
            'status' => CollectionStatus::class,
            'currency' => Currency::class,
            'amount_minor' => 'integer',
            'paid_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function money(): Money
    {
        return Money::fromMinor($this->amount_minor, $this->currency);
    }
}
