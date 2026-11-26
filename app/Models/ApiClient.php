<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiClient extends Model
{
    protected $guarded = [];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'rate_limit_per_minute' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
    }

    public function isSandbox(): bool
    {
        return $this->environment === 'sandbox';
    }

    public static function findByRawKey(string $rawKey): ?self
    {
        return static::query()
            ->where('key_hash', hash('sha256', $rawKey))
            ->where('active', true)
            ->first();
    }
}
