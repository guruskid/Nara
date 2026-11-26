<?php

namespace App\Enums;

enum Currency: string
{
    case NGN = 'NGN';
    case USD = 'USD';
    case GBP = 'GBP';
    case EUR = 'EUR';

    public function precision(): int
    {
        return match ($this) {
            self::NGN, self::USD, self::GBP, self::EUR => 2,
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::NGN => '₦',
            self::USD => '$',
            self::GBP => '£',
            self::EUR => '€',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::NGN => 'Nigerian Naira',
            self::USD => 'United States Dollar',
            self::GBP => 'British Pound',
            self::EUR => 'Euro',
        };
    }

    public function flag(): string
    {
        return match ($this) {
            self::NGN => '🇳🇬',
            self::USD => '🇺🇸',
            self::GBP => '🇬🇧',
            self::EUR => '🇪🇺',
        };
    }

    /**
     * @return array<int, self>
     */
    public static function collectionCurrencies(): array
    {
        return [self::NGN, self::USD];
    }

    /**
     * @return array<int, self>
     */
    public static function settlementCurrencies(): array
    {
        return [self::NGN, self::USD];
    }
}
