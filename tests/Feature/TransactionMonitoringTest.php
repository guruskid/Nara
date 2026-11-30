<?php

namespace Tests\Feature;

use App\Services\Risk\TransactionMonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class TransactionMonitoringTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_orders_just_below_the_review_threshold_raise_a_structuring_review(): void
    {
        config(['fraud.monitoring.structuring_count' => 1]);

        $this->createNaraOrder(amount: '1700000', accountNumber: '7000000001')->order;
        $second = $this->createNaraOrder(amount: '1700000', accountNumber: '7000000002')->order;

        $assessment = app(TransactionMonitoringService::class)->assessOrder($second->refresh());

        $this->assertSame('review', $assessment['status']);
        $this->assertStringContainsString('structuring', strtolower(implode(' ', $assessment['reasons'])));
    }
}
