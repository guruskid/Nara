<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentRecovery extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'currency' => Currency::class,
            'payload' => 'array',
            'resolved_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'last_alerted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $recovery): void {
            $recovery->sla_due_at ??= now()->addHours((int) config('nara.recovery.sla_hours', 24));
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'assigned_to_admin_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'resolved_by_admin_id');
    }
}
