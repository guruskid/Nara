<?php

namespace Tests\Unit;

use App\Support\Totp;
use Tests\TestCase;

class TotpTest extends TestCase
{
    public function test_generated_secret_produces_verifiable_codes(): void
    {
        $secret = Totp::generateSecret();
        $code = Totp::code($secret);

        $this->assertTrue(Totp::verify($secret, $code));
        $this->assertFalse(Totp::verify($secret, '000000'));
    }

    public function test_invalid_code_formats_are_rejected(): void
    {
        $secret = Totp::generateSecret();

        $this->assertFalse(Totp::verify($secret, ''));
        $this->assertFalse(Totp::verify($secret, 'abcdef'));
        $this->assertFalse(Totp::verify($secret, '12345'));
    }

    public function test_recovery_codes_are_unique_and_readable(): void
    {
        $codes = Totp::recoveryCodes(8);

        $this->assertCount(8, $codes);
        $this->assertCount(8, array_unique($codes));
        $this->assertTrue(collect($codes)->every(fn (string $code): bool => strlen($code) === 8));
    }
}
