<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SettingChangeLog extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'old_value' => 'json',
            'new_value' => 'json',
        ];
    }
}
