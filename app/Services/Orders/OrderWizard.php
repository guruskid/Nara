<?php

namespace App\Services\Orders;

use Illuminate\Support\Facades\Session;

final class OrderWizard
{
    private const KEY = 'nara.order_draft';

    /**
     * @return array<string, mixed>
     */
    public function draft(): array
    {
        $draft = Session::get(self::KEY, []);

        return is_array($draft) ? $draft : [];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function merge(array $values): void
    {
        Session::put(self::KEY, array_merge($this->draft(), $values));
    }

    public function forget(string $key): void
    {
        $draft = $this->draft();
        unset($draft[$key]);
        Session::put(self::KEY, $draft);
    }

    public function clear(): void
    {
        Session::forget(self::KEY);
    }

    public function has(string ...$keys): bool
    {
        $draft = $this->draft();

        foreach ($keys as $key) {
            if (blank($draft[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->draft()[$key] ?? $default;
    }

    public function resetVerification(): void
    {
        $draft = $this->draft();

        foreach (['bank_code', 'bank_name', 'account_number', 'account_name', 'verified_at', 'verification_provider'] as $key) {
            unset($draft[$key]);
        }

        Session::put(self::KEY, $draft);
    }
}
