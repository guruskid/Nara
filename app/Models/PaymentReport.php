<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentReport extends Model
{
    public const REASONS = [
        'not_received' => 'Payment not received by recipient',
        'wrong_amount' => 'Wrong amount credited',
        'duplicate' => 'I paid twice',
        'fraud' => 'Suspected fraud',
        'other' => 'Something else',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
            'replied_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function repliedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'replied_by_admin_id');
    }
}
