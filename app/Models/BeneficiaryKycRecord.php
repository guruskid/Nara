<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BeneficiaryKycRecord extends Model
{
    protected $guarded = [];

    protected $hidden = [
        'date_of_birth_encrypted',
        'phone_encrypted',
        'address_encrypted',
        'id_number_encrypted',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth_encrypted' => 'encrypted',
            'phone_encrypted' => 'encrypted',
            'address_encrypted' => 'encrypted',
            'id_number_encrypted' => 'encrypted',
            'metadata' => 'array',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    public function idNumber(): ?string
    {
        return $this->id_number_encrypted;
    }

    public function phone(): ?string
    {
        return $this->phone_encrypted;
    }

    public function address(): ?string
    {
        return $this->address_encrypted;
    }

    public function dateOfBirth(): ?string
    {
        return $this->date_of_birth_encrypted;
    }
}
