<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\ApiClient;
use App\Models\ApiRequestLog;
use App\Models\Refund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class AdminOperationsTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_can_create_another_admin(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.users.store'), [
                'name' => 'Finance Person',
                'email' => 'finance-person@usenara.ng',
                'role' => 'finance',
                'password' => 'StrongPassword!1',
                'password_confirmation' => 'StrongPassword!1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('admin_users', [
            'email' => 'finance-person@usenara.ng',
            'role' => 'finance',
            'is_active' => true,
        ]);
    }

    public function test_admin_cannot_deactivate_their_own_account(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.users.toggle', $admin))
            ->assertSessionHasErrors('role');

        $this->assertTrue($admin->refresh()->is_active);
    }

    public function test_admin_cannot_demote_the_last_super_admin(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'read_only',
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('role');

        $this->assertSame('super_admin', $admin->refresh()->role->value);
    }

    public function test_queue_and_refund_consoles_render(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.queue.index'))
            ->assertOk()
            ->assertSee('Queue monitor');

        $client = ApiClient::query()->create([
            'name' => 'Console client',
            'key_prefix' => 'test',
            'key_hash' => hash('sha256', 'test-key'),
            'environment' => 'sandbox',
            'rate_limit_per_minute' => 60,
            'active' => true,
        ]);

        $order = $this->createNaraOrder()->order;

        Refund::query()->create([
            'payment_order_id' => $order->id,
            'provider' => 'sandbox',
            'amount_minor' => 1000,
            'currency' => 'NGN',
            'status' => 'pending',
            'idempotency_key' => 'refund-test-1',
            'reason' => 'Test refund',
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.refunds.index'))
            ->assertOk()
            ->assertSee('Refunds');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.payment-reports.index'))
            ->assertOk()
            ->assertSee('Payer reports');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.deletion-requests.index'))
            ->assertOk()
            ->assertSee('Account deletion requests');

        $this->assertTrue($client->exists);
    }

    public function test_api_log_pruning_removes_old_rows_only(): void
    {
        $client = ApiClient::query()->create([
            'name' => 'Log client',
            'key_prefix' => 'test',
            'key_hash' => hash('sha256', 'log-key'),
            'environment' => 'sandbox',
            'rate_limit_per_minute' => 60,
            'active' => true,
        ]);

        $old = ApiRequestLog::query()->create([
            'api_client_id' => $client->id,
            'method' => 'GET',
            'path' => '/api/v1/currencies',
            'status_code' => 200,
            'duration_ms' => 5,
            'created_at' => now()->subDays(45),
        ]);

        $fresh = ApiRequestLog::query()->create([
            'api_client_id' => $client->id,
            'method' => 'GET',
            'path' => '/api/v1/banks',
            'status_code' => 200,
            'duration_ms' => 5,
            'created_at' => now(),
        ]);

        $this->artisan('nara:prune-api-logs --days=30')->assertSuccessful();

        $this->assertDatabaseMissing('api_request_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('api_request_logs', ['id' => $fresh->id]);
    }

    private function superAdmin(): AdminUser
    {
        return AdminUser::query()->where('role', 'super_admin')->firstOrFail();
    }
}
