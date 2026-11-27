<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaunchCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_artisan_can_enable_and_disable_the_launch_lockdown(): void
    {
        $this->artisan('nara:launch', ['state' => 'on'])->assertSuccessful();
        $this->assertTrue(SystemSetting::bool('coming_soon_enabled', false));
        $this->get(route('home'))->assertOk()->assertSee('NARA is almost ready');

        $this->artisan('nara:launch', ['state' => 'off'])->assertSuccessful();
        $this->assertFalse(SystemSetting::bool('coming_soon_enabled', true));
        $this->get(route('home'))->assertOk();
    }

    public function test_artisan_reports_the_current_state(): void
    {
        SystemSetting::updateOrCreate(
            ['key' => 'coming_soon_enabled'],
            ['value' => true, 'type' => 'boolean', 'group' => 'general', 'label' => 'Launch lockdown'],
        );

        $this->artisan('nara:launch', ['state' => 'status'])
            ->expectsOutput('Launch lockdown is ON.')
            ->assertSuccessful();
    }
}
