<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvidenceExport extends Model
{
    protected $guarded = [];

    public function legalRequest(): BelongsTo
    {
        return $this->belongsTo(LegalRequest::class);
    }
}
