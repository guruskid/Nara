<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalRequest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'due_at' => 'datetime',
            'preservation_started_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    public function holds(): HasMany
    {
        return $this->hasMany(LegalHold::class);
    }

    public function exports(): HasMany
    {
        return $this->hasMany(EvidenceExport::class);
    }

    public function accessLinks(): HasMany
    {
        return $this->hasMany(EvidenceAccessLink::class)->latest('id');
    }
}
