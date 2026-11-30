<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailDomainProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'order_count' => 'integer',
            'address_count' => 'integer',
            'beneficiary_count' => 'integer',
            'is_disposable' => 'boolean',
            'is_free' => 'boolean',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
