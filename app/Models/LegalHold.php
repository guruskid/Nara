<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class LegalHold extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['released_at' => 'datetime'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function legalRequest(): BelongsTo
    {
        return $this->belongsTo(LegalRequest::class);
    }
}
