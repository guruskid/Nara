<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class TransactionSearchTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_find_a_transaction_by_creator_email(): void
    {
        $order = $this->createNaraOrder(email: 'search-me@example.com')->order;
        $admin = AdminUser::query()->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.transactions.index', ['q' => 'search-me@example.com']))
            ->assertOk()
            ->assertSee($order->public_reference)
            ->assertSee('search-me@example.com');
    }
}
