<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\User;
use App\Services\Api\ApiKeyService;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class PhaseSevenTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_organisations_are_created_and_shared_clients_are_accessible(): void
    {
        $owner = User::factory()->create();
        $owner->refresh();
        $member = User::factory()->create();
        $member->refresh();

        $issued = app(ApiKeyService::class)->issue('Shared client', 'sandbox', 60, $owner->id);
        $client = $issued['client']->refresh();

        $this->assertNotNull($client->organisation_id);
        $this->assertTrue($owner->canManageApiClient($client));
        $this->assertFalse($member->canManageApiClient($client));

        $organisation = Organisation::query()->findOrFail($client->organisation_id);
        $organisation->members()->create(['user_id' => $member->id, 'role' => 'developer']);

        $this->assertTrue($member->accessibleApiClients()->whereKey($client->id)->exists());
        $this->assertFalse($member->canManageApiClient($client));

        $organisation->members()->where('user_id', $member->id)->update(['role' => 'admin']);
        $this->assertTrue($member->canManageApiClient($client->refresh()));
    }

    public function test_owner_can_add_and_remove_organisation_members(): void
    {
        $owner = User::factory()->create();
        $owner->refresh();
        $invitee = User::factory()->create();
        $invitee->refresh();

        app(ApiKeyService::class)->issue('Owner client', 'sandbox', 60, $owner->id);

        $this->actingAs($owner)->get(route('developer.organisation.show'))->assertOk()->assertSee('Members');

        $this->actingAs($owner)->post(route('developer.organisation.members.store'), [
            'email' => $invitee->email,
            'role' => 'developer',
        ])->assertRedirect();

        $this->assertDatabaseHas('organisation_members', [
            'user_id' => $invitee->id,
            'role' => 'developer',
        ]);

        $member = $owner->currentOrganisation()->members()->where('user_id', $invitee->id)->firstOrFail();

        $this->actingAs($owner)->delete(route('developer.organisation.members.destroy', $member))
            ->assertRedirect();

        $this->assertDatabaseMissing('organisation_members', ['id' => $member->id]);
    }

    public function test_developer_who_is_not_an_org_admin_cannot_add_members(): void
    {
        $owner = User::factory()->create();
        $owner->refresh();
        $member = User::factory()->create();
        $member->refresh();

        $organisation = $owner->personalOrganisation();
        $organisation->members()->create(['user_id' => $member->id, 'role' => 'developer']);

        $this->actingAs($member)->post(route('developer.organisation.members.store'), [
            'email' => 'someone@example.com',
            'role' => 'developer',
        ])->assertForbidden();
    }

    public function test_monthly_statement_and_csv_export(): void
    {
        $owner = User::factory()->create();
        $owner->refresh();
        $issued = app(ApiKeyService::class)->issue('Statement client', 'sandbox', 60, $owner->id);

        $order = app(OrderService::class)->create([
            'collection_currency' => 'NGN',
            'settlement_currency' => 'NGN',
            'amount' => '1000',
            'expiry_minutes' => 60,
            'creator_name' => 'Statement Creator',
            'creator_email' => 'statement@example.com',
            'bank_code' => '058',
            'account_number' => '8888999900',
            'terms_accepted' => true,
            'api_client_id' => $issued['client']->id,
        ])->order;

        $this->markOrderSettled($order, [
            'net_settlement_amount_minor' => 99000,
            'commission_amount_minor' => 1000,
            'provider_fee_minor' => 0,
        ]);

        $this->actingAs($owner)->get(route('developer.statements.index'))
            ->assertOk()
            ->assertSee('Settlement statements')
            ->assertSee($order->public_reference);

        $response = $this->actingAs($owner)->get(route('developer.statements.export'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString($order->public_reference, $response->streamedContent());
    }

    public function test_developer_can_revoke_other_sessions(): void
    {
        $user = User::factory()->create();
        $user->refresh();

        $this->actingAs($user)
            ->withSession(['user_session_version' => 0])
            ->post(route('developer.security.sessions.revoke'))
            ->assertRedirect(route('developer.security'));

        $this->assertSame(1, $user->refresh()->session_version);
    }

    public function test_stale_developer_session_is_redirected_to_login(): void
    {
        $user = User::factory()->create();
        $user->refresh();
        $user->update(['session_version' => 2]);

        $this->actingAs($user)
            ->withSession(['user_session_version' => 1])
            ->get(route('developer.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_request_id_is_exposed_and_preserved(): void
    {
        $this->get('/')->assertHeader('X-Request-ID');

        $this->withHeader('X-Request-ID', 'smoke-request-123')
            ->get('/')
            ->assertHeader('X-Request-ID', 'smoke-request-123');
    }

    public function test_queue_heartbeat_is_reported_by_health_endpoint(): void
    {
        Cache::flush();

        $this->artisan('nara:queue-heartbeat')->assertSuccessful();

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('queue.worker_healthy', true);
    }

    public function test_health_monitor_reports_a_missing_queue_worker(): void
    {
        Mail::fake();
        Cache::flush();
        Cache::put('nara.scheduler.heartbeat', now()->toIso8601String(), now()->addMinutes(15));

        $this->artisan('nara:monitor-health')->assertFailed();
    }

    public function test_queue_heartbeat_records_scheduler_and_worker_heartbeats(): void
    {
        Mail::fake();
        Cache::flush();

        $this->artisan('nara:queue-heartbeat')->assertSuccessful();

        $this->assertNotNull(Cache::get('nara.scheduler.heartbeat'));
        $this->assertNotNull(Cache::get('nara.queue.heartbeat'));
    }

    public function test_health_monitor_succeeds_when_systems_are_healthy(): void
    {
        Mail::fake();
        Cache::flush();
        $this->artisan('nara:queue-heartbeat')->assertSuccessful();

        $this->artisan('nara:monitor-health')->assertSuccessful();
    }
}
