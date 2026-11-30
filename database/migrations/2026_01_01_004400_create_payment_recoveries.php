<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_recoveries', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 40);
            $table->string('provider_transaction_id', 191);
            $table->string('provider_reference', 191)->nullable();
            $table->string('order_reference', 191)->nullable()->index();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->string('currency', 3)->nullable();
            $table->string('receiving_account', 100)->nullable();
            $table->string('status', 20)->default('unmatched')->index();
            $table->text('reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('assigned_to_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('resolved_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_transaction_id'], 'recovery_provider_txn_unique');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_recoveries');
    }
};
