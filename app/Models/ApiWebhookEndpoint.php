<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiWebhookEndpoint extends Model
{
    public const EVENTS = [
        'order.created' => 'Payment request created',
        'order.paid' => 'Payment received',
        'order.requires_review' => 'Payment needs review',
        'order.processing' => 'Settlement processing',
        'order.settled' => 'Settlement completed',
        'order.failed' => 'Settlement failed',
        'order.expired' => 'Payment request expired',
        'ping' => 'Test delivery',
    ];

    protected $guarded = [];

    protected $hidden = ['secret_encrypted'];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'secret_encrypted' => 'encrypted',
            'active' => 'boolean',
            'failure_count' => 'integer',
            'last_success_at' => 'datetime',
            'last_failure_at' => 'datetime',
        ];
    }

    public function apiClient(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(ApiWebhookDelivery::class);
    }

    public function secret(): string
    {
        return (string) $this->secret_encrypted;
    }

    /**
     * @return array<int, string>
     */
    public function eventList(): array
    {
        return array_values(array_intersect((array) $this->events, array_keys(self::EVENTS)));
    }

    public function subscribesTo(string $event): bool
    {
        return in_array($event, (array) $this->events, true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
