<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRequest;
use App\Models\AdminUser;
use App\Models\ApiClient;
use App\Models\PaymentReport;
use App\Models\SavedBeneficiary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class PrivacyAndTrustTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_authenticated_creator_can_save_a_beneficiary_for_reuse(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('create.currency.store'), ['collection_currency' => 'NGN']);
        $this->actingAs($user)
            ->post(route('create.amount.store'), ['amount' => '5000', 'expiry_minutes' => 60]);

        $this->actingAs($user)->post(route('create.beneficiary.verify'), [
            'bank_code' => '058',
            'account_number' => '1234567890',
            'creator_name' => 'Saved Creator',
            'creator_email' => 'saved@example.com',
            'save_beneficiary' => '1',
        ])->assertRedirect(route('create.verify-email'));

        $saved = SavedBeneficiary::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('1234567890', $saved->accountNumber());
        $this->assertSame('058', $saved->bank_code);

        $this->actingAs($user)->get(route('create.beneficiary'))
            ->assertOk()
            ->assertSee('Saved accounts');
    }

    public function test_payer_can_report_a_payment_problem(): void
    {
        $order = $this->createNaraOrder()->order;

        $this->get(route('pay.show', ['token' => $order->publicToken()]))
            ->assertOk()
            ->assertSee('Report a problem with this payment');

        $this->post(route('pay.report', ['token' => $order->publicToken()]), [
            'reason' => 'not_received',
            'message' => 'My bank says the transfer was successful but the recipient has not received it.',
            'reporter_email' => 'payer@example.com',
        ])->assertRedirect();

        $report = PaymentReport::query()->firstOrFail();

        $this->assertSame($order->id, $report->payment_order_id);
        $this->assertSame('open', $report->status);
    }

    public function test_developer_can_export_their_data(): void
    {
        $user = User::factory()->create();
        $user->refresh();

        ApiClient::query()->create([
            'user_id' => $user->id,
            'name' => 'Export client',
            'key_prefix' => 'test',
            'key_hash' => hash('sha256', 'export-key'),
            'environment' => 'sandbox',
            'rate_limit_per_minute' => 60,
            'active' => true,
        ]);

        $this->actingAs($user)->get(route('developer.profile'))
            ->assertOk()
            ->assertSee('Download my data');

        $response = $this->actingAs($user)->get(route('developer.profile.export'));

        $response->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="nara-data-export-'.$user->id.'.json"')
            ->assertJsonPath('account.email', $user->email)
            ->assertJsonCount(1, 'api_clients');
    }

    public function test_account_deletion_request_can_be_approved_and_anonymises_the_user(): void
    {
        $user = User::factory()->create();
        $user->refresh();

        $this->actingAs($user)->post(route('developer.profile.deletion'), [
            'reason' => 'No longer needed',
            'confirm_deletion' => '1',
        ])->assertRedirect();

        $deletion = AccountDeletionRequest::query()->firstOrFail();
        $this->assertSame('pending', $deletion->status);

        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.deletion-requests.approve', $deletion))
            ->assertRedirect();

        $user->refresh();

        $this->assertFalse($user->is_active);
        $this->assertSame('deleted-'.$user->id.'@invalid.local', $user->email);
        $this->assertSame('completed', $deletion->refresh()->status);
    }

    public function test_personal_data_pruning_only_touches_old_terminal_orders(): void
    {
        $old = $this->createNaraOrder()->order;
        $old->forceFill(['created_at' => now()->subDays(400)])->save();

        DB::table('payment_orders')->where('id', $old->id)->update([
            'status' => 'settled',
            'creator_email_encrypted' => encrypt('old@example.com'),
            'creator_email_hash' => hash('sha256', 'old@example.com'),
        ]);

        $fresh = $this->createNaraOrder(accountNumber: '9876543210')->order;

        $this->artisan('nara:prune-personal-data --days=365 --force')->assertSuccessful();

        $this->assertNull(DB::table('payment_orders')->where('id', $old->id)->value('creator_email_encrypted'));
        $this->assertNotNull(DB::table('payment_orders')->where('id', $fresh->id)->value('creator_email_encrypted'));
    }
}
