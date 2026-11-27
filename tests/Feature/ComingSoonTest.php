<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComingSoonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_coming_soon_page_is_available(): void
    {
        $this->get(route('coming-soon'))
            ->assertOk()
            ->assertSee('Opening soon')
            ->assertSee('NARA is almost ready')
            ->assertDontSee('waitlist')
            ->assertDontSee('Developer access')
            ->assertDontSee('Contact the team');
    }

    public function test_home_can_switch_to_coming_soon_mode(): void
    {
        SystemSetting::updateOrCreate(
            ['key' => 'coming_soon_enabled'],
            ['value' => true, 'type' => 'boolean', 'group' => 'general', 'label' => 'Show coming-soon page on homepage'],
        );

        $this->get(route('home'))->assertOk()->assertSee('NARA is almost ready');
        $this->get(route('pricing'))->assertOk()->assertSee('NARA is almost ready');
        $this->get(route('admin.login'))->assertOk();
        $this->get(route('coming-soon'))->assertOk()->assertSee('NARA is almost ready');
        $this->getJson('/api/v1/currencies')->assertStatus(503);
        $this->get('/webhooks/sandbox')->assertStatus(405);
    }
}
