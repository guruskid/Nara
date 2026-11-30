<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettlementCountryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_nigerian_visitor_sees_nigerian_settlement_message(): void
    {
        $this->withHeader('CF-IPCountry', 'NG')
            ->get(route('create.start'))
            ->assertOk()
            ->assertSee('You are visiting from')
            ->assertSee('Nigeria')
            ->assertSee('bank account in')
            ->assertSee('NGN');
    }

    public function test_ghanaian_visitor_sees_ghana_not_enabled_message(): void
    {
        $this->withHeader('CF-IPCountry', 'GH')
            ->get(route('create.start'))
            ->assertOk()
            ->assertSee('You are visiting from')
            ->assertSee('Ghana')
            ->assertSee('not enabled yet')
            ->assertSee('Nigerian bank account in NGN');
    }

    public function test_other_african_visitor_is_detected_without_promising_local_settlement(): void
    {
        $this->withHeader('CF-IPCountry', 'KE')
            ->get(route('create.start'))
            ->assertOk()
            ->assertSee('Kenya')
            ->assertSee('not enabled yet')
            ->assertSee('Nigerian bank account in NGN');
    }

    public function test_unknown_country_falls_back_to_nigeria(): void
    {
        $this->withHeader('CF-IPCountry', 'XX')
            ->get(route('create.start'))
            ->assertOk()
            ->assertSee('You are visiting from')
            ->assertSee('Nigeria');
    }
}
