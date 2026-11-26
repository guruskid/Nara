<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SystemSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'value' => 'json',
            'is_public' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $setting) => Cache::forget('nara.setting.'.$setting->key));
        static::deleted(fn (self $setting) => Cache::forget('nara.setting.'.$setting->key));
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever('nara.setting.'.$key, function () use ($key, $default): mixed {
            $setting = static::query()->where('key', $key)->first();

            return $setting?->value ?? $default;
        });
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = static::get($key, $default);

        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = static::get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * @return array<int, mixed>
     */
    public static function array(string $key, array $default = []): array
    {
        $value = static::get($key, $default);

        return is_array($value) ? $value : $default;
    }
}
