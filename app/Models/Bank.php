<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Model;

class Bank extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'currency' => Currency::class,
            'active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActiveFor(Builder|\Illuminate\Database\Eloquent\Builder $query, Currency $currency): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('currency', $currency->value)->where('active', true)->orderBy('sort_order')->orderBy('name');
    }
}
