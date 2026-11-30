<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeviceProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
