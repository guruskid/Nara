<?php

namespace Tests\Feature;

use App\Mail\AdminAlert;
use App\Models\AdminUser;
use App\Models\SettingChangeLog;
use App\Models\SystemSetting;
use App\Services\Admin\SettingChangeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SettingHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
    }

    public function test_threshold_below_code_floor_is_rejected(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.settings.update'), [
                'settings' => [
                    'beneficiary_kyc_threshold_NGN_minor' => 1000,
                ],
            ])
            ->assertSessionHasErrors('settings.beneficiary_kyc_threshold_NGN_minor');

        $this->assertDatabaseCount('setting_change_requests', 0);
    }

    public function test_sensitive_change_requires_a_second_administrator_and_is_logged(): void
    {
        $requester = $this->superAdmin();
        $approver = AdminUser::query()->create([
            'name' => 'Second Approver',
            'email' => 'second-approver@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $changes = [
            'beneficiary_kyc_threshold_NGN_minor' => [
                'old' => 50000000,
                'new' => 60000000,
                'type' => 'integer',
                'group' => 'risk',
                'label' => 'Beneficiary KYC threshold NGN',
            ],
        ];

        $request = app(SettingChangeService::class)->request($changes, $requester);

        $this->assertSame('pending', $request->status);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'beneficiary_kyc_threshold_NGN_minor',
            'value' => 50000000,
        ]);

        $this->expectException(ValidationException::class);
        app(SettingChangeService::class)->approve($request, $requester);
    }

    public function test_second_administrator_can_approve_a_sensitive_change(): void
    {
        $requester = $this->superAdmin();
        $approver = AdminUser::query()->create([
            'name' => 'Second Approver',
            'email' => 'second-approver@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $changes = [
            'beneficiary_kyc_threshold_NGN_minor' => [
                'old' => 50000000,
                'new' => 60000000,
                'type' => 'integer',
                'group' => 'risk',
                'label' => 'Beneficiary KYC threshold NGN',
            ],
        ];

        $request = app(SettingChangeService::class)->request($changes, $requester);
        app(SettingChangeService::class)->approve($request, $approver);

        $this->assertSame('approved', $request->refresh()->status);
        $this->assertSame(60000000, SystemSetting::query()->where('key', 'beneficiary_kyc_threshold_NGN_minor')->firstOrFail()->value);

        $this->assertDatabaseHas('setting_change_logs', [
            'key' => 'beneficiary_kyc_threshold_NGN_minor',
            'source' => 'admin_approved',
        ]);
    }

    public function test_integrity_command_alerts_when_sensitive_setting_is_changed_outside_approval(): void
    {
        Cache::flush();

        SystemSetting::query()->updateOrCreate(
            ['key' => 'beneficiary_kyc_threshold_NGN_minor'],
            [
                'value' => 60000000,
                'type' => 'integer',
                'group' => 'risk',
                'label' => 'Beneficiary KYC threshold NGN',
            ],
        );

        $this->artisan('nara:verify-settings')->assertFailed();

        Mail::assertQueued(AdminAlert::class);
    }

    public function test_integrity_command_passes_with_approved_values(): void
    {
        Cache::flush();

        SettingChangeLog::query()->create([
            'administrator_id' => $this->superAdmin()->id,
            'key' => 'beneficiary_kyc_threshold_NGN_minor',
            'old_value' => 50000000,
            'new_value' => 60000000,
            'source' => 'admin_approved',
        ]);

        SystemSetting::query()->updateOrCreate(
            ['key' => 'beneficiary_kyc_threshold_NGN_minor'],
            [
                'value' => 60000000,
                'type' => 'integer',
                'group' => 'risk',
                'label' => 'Beneficiary KYC threshold NGN',
            ],
        );

        $this->artisan('nara:verify-settings')->assertSuccessful();
    }

    private function superAdmin(): AdminUser
    {
        return AdminUser::query()->where('role', 'super_admin')->firstOrFail();
    }
}
