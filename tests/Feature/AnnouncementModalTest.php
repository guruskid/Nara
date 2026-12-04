<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\SystemSetting;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AnnouncementModalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function enableAnnouncement(array $overrides = []): void
    {
        $values = array_merge([
            'announcement_enabled' => true,
            'announcement_eyebrow' => 'New feature',
            'announcement_title' => 'Faster settlement is here',
            'announcement_body' => "Settlements now arrive sooner.\nNo action is needed.",
            'announcement_cta_label' => 'See what changed',
            'announcement_cta_url' => '/pricing',
            'announcement_tone' => 'success',
        ], $overrides);

        foreach ($values as $key => $value) {
            SystemSetting::query()->updateOrCreate(['key' => $key], [
                'value' => $value,
                'type' => is_bool($value) ? 'boolean' : 'string',
                'group' => 'announcement',
                'label' => $key,
            ]);
            Cache::forget('nara.setting.'.$key);
        }
    }

    public function test_announcement_is_hidden_by_default(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('announcementModal');
    }

    public function test_enabled_announcement_renders_on_public_pages(): void
    {
        $this->enableAnnouncement();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('announcementModal')
            ->assertSee('New feature')
            ->assertSee('Faster settlement is here')
            ->assertSee('Settlements now arrive sooner.')
            ->assertSee('No action is needed.')
            ->assertSee('See what changed')
            ->assertSee('/pricing');
    }

    public function test_announcement_is_suppressed_on_transactional_pages(): void
    {
        $this->enableAnnouncement();

        $this->get(route('create.start'))
            ->assertOk()
            ->assertDontSee('announcementModal');
    }

    public function test_unsafe_cta_urls_are_rejected(): void
    {
        $this->enableAnnouncement(['announcement_cta_url' => 'javascript:alert(1)']);

        $this->assertSame('', app(SettingService::class)->announcement()['cta_url']);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('javascript:alert')
            ->assertDontSee('See what changed');
    }

    public function test_protocol_relative_cta_urls_are_rejected(): void
    {
        $this->enableAnnouncement(['announcement_cta_url' => '//attacker.example/phish']);

        $this->assertSame('', app(SettingService::class)->announcement()['cta_url']);
    }

    public function test_absolute_https_cta_urls_are_allowed(): void
    {
        $this->enableAnnouncement(['announcement_cta_url' => 'https://usenara.ng/updates']);

        $this->assertSame('https://usenara.ng/updates', app(SettingService::class)->announcement()['cta_url']);
    }

    public function test_version_changes_when_the_message_changes(): void
    {
        $this->enableAnnouncement();
        $first = app(SettingService::class)->announcement()['version'];

        SystemSetting::query()->where('key', 'announcement_title')->first()?->update(['value' => 'An updated headline']);
        Cache::forget('nara.setting.announcement_title');

        $second = app(SettingService::class)->announcement()['version'];

        $this->assertNotSame($first, $second);
    }

    public function test_enabled_announcement_without_a_title_is_not_rendered(): void
    {
        $this->enableAnnouncement(['announcement_title' => '']);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('announcementModal');
    }

    public function test_admin_can_enable_the_announcement_from_settings(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.settings.update'), [
                'settings' => [
                    'announcement_enabled' => '1',
                    'announcement_eyebrow' => 'Service update',
                    'announcement_title' => 'Scheduled maintenance',
                    'announcement_body' => 'We will be back shortly.',
                    'announcement_cta_label' => '',
                    'announcement_cta_url' => '',
                    'announcement_tone' => 'warning',
                ],
            ])
            ->assertRedirect();

        $this->assertTrue((bool) SystemSetting::query()->where('key', 'announcement_enabled')->value('value'));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Scheduled maintenance')
            ->assertSee('Service update');
    }

    public function test_admin_can_disable_the_announcement_from_settings(): void
    {
        $this->enableAnnouncement();

        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.settings.update'), [
                'settings' => [
                    'announcement_enabled' => '0',
                ],
            ])
            ->assertRedirect();

        $this->assertFalse((bool) SystemSetting::query()->where('key', 'announcement_enabled')->value('value'));

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('announcementModal');
    }
}
