<?php

namespace App\Support;

use App\Enums\Currency;
use InvalidArgumentException;
use JsonSerializable;

/**
 * Immutable, decimal-safe money value object.
 *
 * Amounts are held as integer minor units (kobo/cents). All arithmetic that
 * involves rates or percentages is performed with BCMath and rounded half-up
 * at the boundary of the target currency's precision.
 */
final class Money implements JsonSerializable
{
    public function __construct(
        public readonly int $minor,
        public readonly Currency $currency,
    ) {}

    public static function zero(Currency $currency): self
    {
        return new self(0, $currency);
    }

    public static function fromMinor(int $minor, Currency $currency): self
    {
        return new self($minor, $currency);
    }

    /**
     * Parse a human-entered decimal amount (e.g. "1000.50") into minor units.
     */
    public static function fromDecimal(string $amount, Currency $currency): self
    {
        $normalised = self::normaliseDecimal($amount);

        if ($normalised === null) {
            throw new InvalidArgumentException('Invalid monetary amount.');
        }

        [$whole, $fraction] = array_pad(explode('.', $normalised, 2), 2, '');
        $precision = $currency->precision();

        if (strlen($fraction) > $precision) {
            throw new InvalidArgumentException(sprintf('%s supports at most %d decimal places.', $currency->value, $precision));
        }

        $fraction = str_pad($fraction, $precision, '0');
        $factor = 10 ** $precision;
        $minor = (int) bcmul($whole, (string) $factor, 0);

        return new self($minor + (int) $fraction, $currency);
    }

    /**
     * @return string|null Decimal representation with the currency precision.
     */
    public static function normaliseDecimal(string $amount): ?string
    {
        $amount = trim($amount);

        if ($amount === '' || ! preg_match('/^\d{1,15}(\.\d{1,6})?$/', $amount)) {
            return null;
        }

        return $amount;
    }

    public function toDecimal(): string
    {
        $factor = 10 ** $this->currency->precision();
        $whole = intdiv($this->minor, $factor);
        $fraction = $this->minor % $factor;

        return $this->currency->precision() === 0
            ? (string) $whole
            : sprintf('%d.%0'.$this->currency->precision().'d', $whole, $fraction);
    }

    public function format(bool $withSymbol = true): string
    {
        $formatted = number_format(
            (float) $this->toDecimal(),
            $this->currency->precision(),
            '.',
            ',',
        );

        return $withSymbol ? $this->currency->symbol().$formatted : $formatted;
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor + $other->minor, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor - $other->minor, $this->currency);
    }

    public function multiply(string $factor, int $scale = 8): self
    {
        $result = bcmul((string) $this->minor, $factor, $scale);

        return new self(self::bcRoundToInt($result), $this->currency);
    }

    public function percentage(int $basisPoints): self
    {
        if ($basisPoints < 0) {
            throw new InvalidArgumentException('Basis points cannot be negative.');
        }

        $result = bcdiv(bcmul((string) $this->minor, (string) $basisPoints, 12), '10000', 8);

        return new self(self::bcRoundToInt($result), $this->currency);
    }

    public function convert(string $rate, Currency $target): self
    {
        if (bccomp($rate, '0', 12) <= 0) {
            throw new InvalidArgumentException('Exchange rate must be positive.');
        }

        $sourceMajor = bcdiv((string) $this->minor, (string) (10 ** $this->currency->precision()), 12);
        $targetMajor = bcmul($sourceMajor, $rate, 12);
        $targetMinor = bcmul($targetMajor, (string) (10 ** $target->precision()), 8);

        return new self(self::bcRoundToInt($targetMinor), $target);
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->minor <=> $other->minor;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->minor === $other->minor;
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isPositive(): bool
    {
        return $this->minor > 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    public function absolute(): self
    {
        return new self(abs($this->minor), $this->currency);
    }

    public function min(self $other): self
    {
        return $this->compareTo($other) <= 0 ? $this : $other;
    }

    public function max(self $other): self
    {
        return $this->compareTo($other) >= 0 ? $this : $other;
    }

    /**
     * @return array{minor: int, currency: string, decimal: string, formatted: string}
     */
    public function toArray(): array
    {
        return [
            'minor' => $this->minor,
            'currency' => $this->currency->value,
            'decimal' => $this->toDecimal(),
            'formatted' => $this->format(),
        ];
    }

    /**
     * @return array{minor: int, currency: string, decimal: string, formatted: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __toString(): string
    {
        return $this->format();
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException('Cannot operate on amounts in different currencies.');
        }
    }

    private static function bcRoundToInt(string $value): int
    {
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        $rounded = (int) bcadd($value, '0.5', 0);

        return $negative ? -$rounded : $rounded;
    }
}
