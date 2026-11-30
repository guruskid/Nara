<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Symfony\Component\HttpFoundation\IpUtils;

class ApiClient extends Model
{
    public const SCOPES = [
        'read' => 'Read orders, banks and currencies',
        'orders.write' => 'Create payment orders',
        'sandbox.write' => 'Simulate sandbox payments',
        'refunds.write' => 'Request refunds',
    ];

    public const DEFAULT_SCOPES = ['read', 'orders.write', 'sandbox.write', 'refunds.write'];

    protected $guarded = [];

    protected $hidden = ['key_hash', 'signing_secret_encrypted'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'rate_limit_per_minute' => 'integer',
            'last_used_at' => 'datetime',
            'scopes' => 'array',
            'allowed_ips' => 'array',
            'expires_at' => 'datetime',
            'signing_secret_encrypted' => 'encrypted',
            'require_request_signing' => 'boolean',
        ];
    }

    public function signingSecret(): ?string
    {
        return $this->signing_secret_encrypted;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function organisation()
    {
        return $this->belongsTo(Organisation::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
    }

    public function isSandbox(): bool
    {
        return $this->environment === 'sandbox';
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function hasScope(string $scope): bool
    {
        if ($this->scopes === null) {
            return true;
        }

        return in_array($scope, (array) $this->scopes, true);
    }

    public function isIpAllowed(?string $ip): bool
    {
        $allowed = (array) ($this->allowed_ips ?? []);

        if ($allowed === []) {
            return true;
        }

        if ($ip === null || $ip === '') {
            return false;
        }

        foreach ($allowed as $range) {
            if (IpUtils::checkIp($ip, (string) $range)) {
                return true;
            }
        }

        return false;
    }

    public static function findByRawKey(string $rawKey): ?self
    {
        return static::query()
            ->where('key_hash', hash('sha256', $rawKey))
            ->where('active', true)
            ->first();
    }
}
