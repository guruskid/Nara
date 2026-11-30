<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditChainEntry extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
