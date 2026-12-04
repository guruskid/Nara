<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMfaEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_without_mfa_is_sent_to_setup_when_enforcement_is_enabled(): void
    {
        config(['nara.security.require_admin_mfa' => true]);
        $this->seed();
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.mfa.setup'))
            ->assertSessionHas('warning');
    }

    public function test_local_mode_can_access_console_without_mfa_when_enforcement_is_disabled(): void
    {
        config(['nara.security.require_admin_mfa' => false]);
        $this->seed();
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk();
    }
}
