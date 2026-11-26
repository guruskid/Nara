<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeveloperLiveDocument extends Model
{
    public const TYPE_LABELS = [
        'company_registration' => 'Company registration document',
        'cac_status_report' => 'CAC status report / company extract',
        'representative_id' => 'Representative government ID',
        'proof_of_address' => 'Proof of business address',
        'authorization_letter' => 'Authorization letter',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'uploaded_at' => 'datetime',
        ];
    }

    public function liveRequest(): BelongsTo
    {
        return $this->belongsTo(DeveloperLiveRequest::class, 'developer_live_request_id');
    }

    public function label(): string
    {
        return self::TYPE_LABELS[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type));
    }

    public function humanSize(): string
    {
        if ($this->size >= 1_048_576) {
            return number_format($this->size / 1_048_576, 1).' MB';
        }

        return number_format(max(1, $this->size / 1024)).' KB';
    }
}
