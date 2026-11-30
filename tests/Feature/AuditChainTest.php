<?php

namespace Tests\Feature;

use App\Models\AuditChainEntry;
use App\Models\ComplianceAuditLog;
use App\Services\Audit\AuditChainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditChainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_compliance_audit_entries_are_hash_chained(): void
    {
        ComplianceAuditLog::query()->create([
            'action' => 'test.first',
            'reason' => 'First audit entry.',
            'ip_address' => '127.0.0.1',
        ]);

        ComplianceAuditLog::query()->create([
            'action' => 'test.second',
            'reason' => 'Second audit entry.',
            'ip_address' => '127.0.0.1',
        ]);

        $this->assertSame(2, AuditChainEntry::query()->count());
        $this->assertSame(1, (int) AuditChainEntry::query()->orderBy('sequence')->first()->sequence);

        $result = app(AuditChainService::class)->verify();

        $this->assertTrue($result['valid']);
        $this->assertSame(2, $result['checked']);
    }

    public function test_tampering_with_the_chain_is_detected(): void
    {
        ComplianceAuditLog::query()->create([
            'action' => 'test.tamper',
            'reason' => 'Entry to tamper.',
            'ip_address' => '127.0.0.1',
        ]);

        AuditChainEntry::query()->where('sequence', 1)->update([
            'payload_hash' => str_repeat('a', 64),
        ]);

        $result = app(AuditChainService::class)->verify();

        $this->assertFalse($result['valid']);
        $this->assertSame(1, $result['broken_at']);
        $this->artisan('nara:verify-audit-chain')->assertFailed();
    }

    public function test_chain_verification_command_passes_on_a_clean_chain(): void
    {
        ComplianceAuditLog::query()->create([
            'action' => 'test.clean',
            'reason' => 'Clean entry.',
            'ip_address' => '127.0.0.1',
        ]);

        $this->artisan('nara:verify-audit-chain')->assertSuccessful();
    }
}
