<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BehaviouralAssessment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'triggered_rules' => 'array',
            'assessed_at' => 'datetime',
            'risk_score' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }
}
