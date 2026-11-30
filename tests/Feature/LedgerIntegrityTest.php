<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Services\Settlements\LedgerIntegrityService;
use App\Services\Settlements\LedgerService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class LedgerIntegrityTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_balanced_ledger_passes_verification(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;

        app(LedgerService::class)->collectionReceived(
            $order,
            Money::fromMinor(100_000, Currency::NGN),
            'sandbox',
        );

        $result = app(LedgerIntegrityService::class)->verify();

        $this->assertTrue($result['valid']);
        $this->assertSame(1, $result['entries']);
        $this->artisan('nara:verify-ledger')->assertSuccessful();
    }

    public function test_unbalanced_entry_is_detected(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;

        DB::table('financial_ledger')->insert([
            'transaction_reference' => 'BROKEN-1',
            'payment_order_id' => $order->id,
            'entry_type' => 'collection',
            'currency' => 'NGN',
            'debit_minor' => 100,
            'credit_minor' => 90,
            'debit_account' => 'provider_clearing:sandbox',
            'credit_account' => 'client_funds_payable',
            'description' => 'Broken entry',
            'idempotency_key' => 'broken-entry-1',
            'created_at' => now(),
        ]);

        $result = app(LedgerIntegrityService::class)->verify();

        $this->assertFalse($result['valid']);
        $this->assertNotEmpty($result['unbalanced_entries']);
        $this->artisan('nara:verify-ledger')->assertFailed();
    }
}
