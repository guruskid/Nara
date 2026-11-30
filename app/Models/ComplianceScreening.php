<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComplianceScreening extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'results' => 'array',
            'match_count' => 'integer',
            'screened_at' => 'datetime',
            'next_screen_at' => 'datetime',
        ];
    }
}
