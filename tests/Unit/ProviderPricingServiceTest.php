<?php

namespace Tests\Unit;

use App\Enums\Currency;
use App\Services\Payments\ProviderPricingService;
use App\Support\Money;
use Tests\TestCase;

class ProviderPricingServiceTest extends TestCase
{
    public function test_monnify_collection_cost_is_capped_and_kept_separate_from_nara_revenue(): void
    {
        $fee = app(ProviderPricingService::class)->collectionFee(
            'monnify',
            Money::fromMinor(100_000_000, Currency::NGN),
        );

        $this->assertNotNull($fee);
        $this->assertSame(200_000, $fee->minor);
    }

    public function test_fincra_virtual_account_cost_uses_its_own_cap(): void
    {
        $fee = app(ProviderPricingService::class)->collectionFee(
            'fincra',
            Money::fromMinor(100_000_000, Currency::NGN),
        );

        $this->assertNotNull($fee);
        $this->assertSame(30_000, $fee->minor);
    }

    public function test_sandbox_has_no_provider_cost(): void
    {
        $this->assertNull(app(ProviderPricingService::class)->collectionFee(
            'sandbox',
            Money::fromMinor(100_000, Currency::NGN),
        ));
    }
}
