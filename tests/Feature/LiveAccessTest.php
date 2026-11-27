<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\DeveloperLiveDocument;
use App\Models\DeveloperLiveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LiveAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    public function test_developer_live_access_page_opens_kyb_form(): void
    {
        $user = $this->developer();

        $this->actingAs($user)
            ->get(route('developer.live-access.show'))
            ->assertOk()
            ->assertSee('Request live access')
            ->assertSee('Business registration number');
    }

    public function test_developer_submits_kyb_and_gets_pending_status(): void
    {
        $user = $this->developer();

        $response = $this->actingAs($user)->post(route('developer.live-access.store'), [
            'legal_name' => 'Acme Payments Ltd',
            'business_type' => 'Limited company',
            'country' => 'NG',
            'website' => 'https://acme.example',
            'registration_number' => 'RC1234567',
            'tax_id' => 'TIN-9988',
            'representative_name' => 'Ada Acme',
            'representative_role' => 'Director',
            'representative_email' => 'ada@acme.example',
            'representative_phone' => '+2348012345678',
            'representative_id_type' => 'National ID / NIN',
            'representative_id_number' => 'NIN123456789',
            'expected_monthly_volume' => '25000000.00',
            'volume_currency' => 'NGN',
            'currencies' => ['NGN', 'GHS'],
            'use_case' => 'We collect payments for marketplace merchants and settle to their bank accounts.',
            'terms_accepted' => '1',
            'company_registration_document' => UploadedFile::fake()->create('certificate.pdf', 120, 'application/pdf'),
            'cac_status_report' => UploadedFile::fake()->create('cac-status.pdf', 120, 'application/pdf'),
            'representative_id_document' => UploadedFile::fake()->create('representative-id.jpg', 120, 'image/jpeg'),
        ]);

        $response->assertRedirect(route('developer.dashboard'));

        $user->refresh();
        $this->assertSame('pending', $user->live_access_status);

        $request = DeveloperLiveRequest::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('pending', $request->status);
        $this->assertSame('RC1234567', $request->registration_number_encrypted);
        $this->assertNotSame('RC1234567', $request->getRawOriginal('registration_number_encrypted'));
        $this->assertCount(3, $request->documents);
        $this->assertSame(3, DeveloperLiveDocument::query()->count());
    }

    public function test_unapproved_developer_cannot_create_live_key(): void
    {
        $user = $this->developer();

        $this->actingAs($user)->post(route('developer.api-keys.store'), [
            'name' => 'Live attempt',
            'environment' => 'live',
        ])->assertSessionHasErrors('environment');

        $this->assertSame(0, $user->apiClients()->count());
    }

    public function test_admin_approves_live_access_and_developer_can_create_live_key(): void
    {
        $user = $this->developer();
        $this->actingAs($user)->post(route('developer.live-access.store'), [
            'legal_name' => 'Acme Payments Ltd',
            'business_type' => 'Limited company',
            'country' => 'NG',
            'website' => 'https://acme.example',
            'registration_number' => 'RC1234567',
            'representative_name' => 'Ada Acme',
            'representative_role' => 'Director',
            'representative_email' => 'ada@acme.example',
            'representative_phone' => '+2348012345678',
            'representative_id_type' => 'National ID / NIN',
            'representative_id_number' => 'NIN123456789',
            'expected_monthly_volume' => '25000000.00',
            'volume_currency' => 'NGN',
            'currencies' => ['NGN'],
            'use_case' => 'We collect payments for marketplace merchants and settle to their bank accounts.',
            'terms_accepted' => '1',
            'company_registration_document' => UploadedFile::fake()->create('certificate.pdf', 120, 'application/pdf'),
            'cac_status_report' => UploadedFile::fake()->create('cac-status.pdf', 120, 'application/pdf'),
            'representative_id_document' => UploadedFile::fake()->create('representative-id.jpg', 120, 'image/jpeg'),
        ]);

        $liveRequest = DeveloperLiveRequest::query()->firstOrFail();
        $admin = AdminUser::query()->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.live-requests.approve', $liveRequest), [
                'admin_notes' => 'KYB confirmed and provider approval in place.',
            ])->assertRedirect();

        $this->assertSame('approved', $liveRequest->refresh()->status);
        $this->assertTrue($user->refresh()->hasLiveAccess());

        $this->actingAs($user)->post(route('developer.api-keys.store'), [
            'name' => 'Production',
            'environment' => 'live',
        ])->assertRedirect(route('developer.dashboard'));

        $client = $user->apiClients()->where('environment', 'live')->firstOrFail();
        $this->assertSame('live', $client->environment);
        $this->assertSame($user->id, $client->user_id);
    }

    public function test_rejected_application_shows_reason_and_blocks_live_key(): void
    {
        $user = $this->developer();
        $this->actingAs($user)->post(route('developer.live-access.store'), [
            'legal_name' => 'Acme Payments Ltd',
            'business_type' => 'Limited company',
            'country' => 'NG',
            'registration_number' => 'RC1234567',
            'representative_name' => 'Ada Acme',
            'representative_role' => 'Director',
            'representative_email' => 'ada@acme.example',
            'representative_phone' => '+2348012345678',
            'representative_id_type' => 'National ID / NIN',
            'representative_id_number' => 'NIN123456789',
            'expected_monthly_volume' => '1000.00',
            'volume_currency' => 'NGN',
            'currencies' => ['NGN'],
            'use_case' => 'We collect payments for marketplace merchants and settle to their bank accounts.',
            'terms_accepted' => '1',
            'company_registration_document' => UploadedFile::fake()->create('certificate.pdf', 120, 'application/pdf'),
            'cac_status_report' => UploadedFile::fake()->create('cac-status.pdf', 120, 'application/pdf'),
            'representative_id_document' => UploadedFile::fake()->create('representative-id.jpg', 120, 'image/jpeg'),
        ]);

        $liveRequest = DeveloperLiveRequest::query()->firstOrFail();
        $admin = AdminUser::query()->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.live-requests.reject', $liveRequest), [
                'reason' => 'Provider has not approved this merchant category.',
            ])->assertRedirect();

        $this->assertSame('rejected', $user->refresh()->live_access_status);
        $this->assertSame('Provider has not approved this merchant category.', $user->live_access_rejection_reason);

        $this->actingAs($user)->post(route('developer.api-keys.store'), [
            'name' => 'Production',
            'environment' => 'live',
        ])->assertSessionHasErrors('environment');
    }

    private function developer(): User
    {
        return User::create([
            'name' => 'Developer Owner',
            'email' => 'owner-live-'.uniqid().'@example.com',
            'password' => 'StrongPassword!1',
            'role' => 'developer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }
}
