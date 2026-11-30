<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SarFiling extends Model
{
    public const STATUSES = ['draft', 'ready', 'submitted', 'accepted', 'rejected'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'subject_snapshot' => 'array',
            'amount_minor' => 'integer',
            'currency' => Currency::class,
            'due_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ComplianceCase::class, 'compliance_case_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }
}
