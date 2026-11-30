<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_destination_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->cascadeOnDelete();
            $table->foreignId('settlement_id')->nullable()->constrained('settlements')->nullOnDelete();
            $table->foreignId('beneficiary_id')->nullable()->constrained('beneficiaries')->nullOnDelete();
            $table->unsignedBigInteger('beneficiary_bank_account_id')->nullable()->index('pda_bank_account_idx');
            $table->foreign('beneficiary_bank_account_id', 'pda_bank_account_fk')
                ->references('id')
                ->on('beneficiary_bank_accounts')
                ->nullOnDelete();
            $table->unsignedSmallInteger('risk_score')->default(0);
            $table->string('risk_level', 20)->default('low');
            $table->json('triggered_rules');
            $table->timestamp('assessed_at')->nullable();
            $table->timestamps();

            $table->index(['payment_order_id', 'assessed_at'], 'pda_order_assessed_idx');
            $table->index(['risk_score', 'assessed_at'], 'pda_score_assessed_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_destination_assessments');
    }
};
