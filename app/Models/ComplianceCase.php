<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplianceCase extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'filed_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'victim_contacted_at' => 'datetime',
            'recovery_amount_minor' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'owner_admin_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'assigned_to_admin_id');
    }
}
