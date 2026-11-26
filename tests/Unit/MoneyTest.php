<?php

namespace Tests\Unit;

use App\Enums\Currency;
use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    #[DataProvider('decimalProvider')]
    public function test_decimal_amounts_are_parsed_into_minor_units(string $input, int $expectedMinor): void
    {
        $money = Money::fromDecimal($input, Currency::NGN);

        $this->assertSame($expectedMinor, $money->minor);
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function decimalProvider(): array
    {
        return [
            'whole' => ['100000', 10_000_000],
            'one decimal' => ['100.5', 10_050],
            'two decimals' => ['100.55', 10_055],
            'leading zero' => ['0.99', 99],
        ];
    }

    public function test_amounts_beyond_currency_precision_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Money::fromDecimal('1.001', Currency::NGN);
    }

    public function test_percentage_uses_decimal_safe_rounding(): void
    {
        $money = Money::fromMinor(10_000_000, Currency::NGN);

        $this->assertSame(100_000, $money->percentage(100)->minor);
        $this->assertSame(150_000, $money->percentage(150)->minor);
        $this->assertSame(1, Money::fromMinor(1, Currency::NGN)->percentage(5000)->minor);
    }

    public function test_conversion_rounds_to_target_minor_units(): void
    {
        $usd = Money::fromMinor(20_000, Currency::USD);

        $this->assertSame(30_000_000, $usd->convert('1500', Currency::NGN)->minor);
        $this->assertSame(30_045_000, $usd->convert('1502.25', Currency::NGN)->minor);
    }

    public function test_arithmetic_rejects_mixed_currencies(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Money::fromMinor(100, Currency::NGN)->add(Money::fromMinor(100, Currency::USD));
    }

    public function test_formatting_uses_currency_symbol_and_precision(): void
    {
        $this->assertSame('₦1,234.50', Money::fromMinor(123_450, Currency::NGN)->format());
        $this->assertSame('$12.05', Money::fromMinor(1_205, Currency::USD)->format());
    }
}
