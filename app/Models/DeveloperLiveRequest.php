<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeveloperLiveRequest extends Model
{
    protected $guarded = [];

    protected $hidden = [
        'registration_number_encrypted',
        'tax_id_encrypted',
        'representative_phone_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'registration_number_encrypted' => 'encrypted',
            'tax_id_encrypted' => 'encrypted',
            'representative_phone_encrypted' => 'encrypted',
            'representative_id_number_encrypted' => 'encrypted',
            'expected_monthly_volume_minor' => 'integer',
            'currencies' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function documents()
    {
        return $this->hasMany(DeveloperLiveDocument::class)->latest('id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewed_by_admin_id');
    }

    public function volumeMoney(): ?Money
    {
        if ($this->expected_monthly_volume_minor === null || $this->volume_currency === null) {
            return null;
        }

        $currency = Currency::tryFrom($this->volume_currency);

        return $currency ? Money::fromMinor($this->expected_monthly_volume_minor, $currency) : null;
    }
}
