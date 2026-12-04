<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reconciliation_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 40);
            $table->string('statement_reference', 191);
            $table->foreignId('reconciliation_report_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->foreignId('collection_id')->nullable()->constrained('collections')->nullOnDelete();
            $table->foreignId('payout_id')->nullable()->constrained('payouts')->nullOnDelete();
            $table->unsignedBigInteger('statement_amount_minor')->nullable();
            $table->string('statement_currency', 3)->nullable();
            $table->string('statement_status', 40)->nullable();
            $table->string('exception_type', 30)->index();
            $table->string('status', 20)->default('open')->index();
            $table->text('details')->nullable();
            $table->foreignId('assigned_to_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('resolved_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'statement_reference'], 'recon_exception_provider_reference_unique');
            $table->index(['provider', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reconciliation_exceptions');
    }
};
