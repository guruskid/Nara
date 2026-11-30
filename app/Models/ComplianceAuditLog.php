<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComplianceAuditLog extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'previous_state' => 'array',
            'new_state' => 'array',
        ];
    }
}
