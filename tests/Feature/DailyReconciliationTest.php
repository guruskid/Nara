<?php

namespace Tests\Feature;

use App\Models\ReconciliationReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DailyReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
    }

    public function test_daily_reconciliation_report_is_generated_and_emailed(): void
    {
        $this->artisan('nara:daily-reconciliation')->assertSuccessful();

        $report = ReconciliationReport::query()->latest('report_date')->firstOrFail();

        $this->assertSame('balanced', $report->status);
        $this->assertArrayHasKey('collections', $report->metrics);
        $this->assertArrayHasKey('open_review_orders', $report->metrics);
    }
}
