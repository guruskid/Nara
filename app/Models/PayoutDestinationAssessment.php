<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutDestinationAssessment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'risk_score' => 'integer',
            'triggered_rules' => 'array',
            'assessed_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewed_by_admin_id');
    }

    public function isApproved(): bool
    {
        return $this->review_status === 'approved';
    }
}
