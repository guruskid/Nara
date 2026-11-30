<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FraudWatchlistIdentity extends Model
{
    protected $guarded = [];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(FraudWatchlistEntry::class, 'fraud_watchlist_entry_id');
    }

    public function blockedIdentity(): BelongsTo
    {
        return $this->belongsTo(BlockedIdentity::class);
    }
}
