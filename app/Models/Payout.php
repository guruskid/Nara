<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PayoutStatus;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payout extends Model
{
    protected $guarded = [];

    protected $hidden = ['provider_payload'];

    protected function casts(): array
    {
        return [
            'status' => PayoutStatus::class,
            'currency' => Currency::class,
            'amount_minor' => 'integer',
            'client_reference' => 'string',
            'attempts' => 'integer',
            'last_checked_at' => 'datetime',
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
            'provider_payload' => 'array',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }

    public function amountMoney(): Money
    {
        return Money::fromMinor($this->amount_minor, $this->currency);
    }
}
