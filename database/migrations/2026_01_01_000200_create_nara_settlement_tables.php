<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->unique()->constrained('payment_orders')->restrictOnDelete();
            $table->foreignId('beneficiary_id')->constrained('beneficiaries')->restrictOnDelete();
            $table->unsignedBigInteger('gross_minor');
            $table->string('gross_currency', 3);
            $table->unsignedBigInteger('commission_minor')->default(0);
            $table->unsignedBigInteger('provider_fee_minor')->default(0);
            $table->unsignedBigInteger('net_minor');
            $table->string('settlement_currency', 3);
            $table->decimal('exchange_rate', 24, 12)->nullable();
            $table->string('payout_reference')->nullable();
            $table->string('status')->index();
            $table->string('idempotency_key')->unique();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('payouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('settlement_id')->constrained('settlements')->restrictOnDelete();
            $table->string('provider', 40);
            $table->string('provider_reference')->index();
            $table->string('client_reference')->unique();
            $table->string('idempotency_key')->unique();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('status')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->string('failure_code')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('provider_payload')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_reference'], 'payout_provider_reference_unique');
        });

        Schema::create('currency_quotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('source_currency', 3);
            $table->string('destination_currency', 3);
            $table->unsignedBigInteger('source_amount_minor');
            $table->unsignedBigInteger('destination_amount_minor')->nullable();
            $table->decimal('rate', 24, 12);
            $table->unsignedBigInteger('provider_fee_minor')->default(0);
            $table->string('provider_fee_currency', 3)->nullable();
            $table->string('provider_reference')->nullable()->index();
            $table->string('status')->default('active');
            $table->timestamp('expires_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['source_currency', 'destination_currency', 'status'], 'currency_quotes_pair_status_index');
        });

        Schema::create('currency_conversions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->foreignId('currency_quote_id')->nullable()->constrained('currency_quotes')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('provider_reference')->nullable()->unique();
            $table->unsignedBigInteger('source_amount_minor');
            $table->unsignedBigInteger('destination_amount_minor')->nullable();
            $table->string('source_currency', 3);
            $table->string('destination_currency', 3);
            $table->decimal('quoted_rate', 24, 12)->nullable();
            $table->decimal('executed_rate', 24, 12)->nullable();
            $table->unsignedBigInteger('fees_minor')->default(0);
            $table->string('status')->index();
            $table->timestamp('executed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->restrictOnDelete();
            $table->foreignId('commission_rule_id')->nullable()->constrained('commission_rules')->nullOnDelete();
            $table->string('currency', 3);
            $table->unsignedBigInteger('gross_minor');
            $table->unsignedInteger('percentage_basis_points')->default(0);
            $table->unsignedBigInteger('fixed_amount_minor')->default(0);
            $table->unsignedBigInteger('commission_minor');
            $table->unsignedBigInteger('provider_fee_minor')->default(0);
            $table->unsignedBigInteger('net_minor');
            $table->json('snapshot')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique('payment_order_id');
        });

        Schema::create('financial_ledger', function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_reference')->index();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->string('entry_type')->index();
            $table->string('currency', 3);
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->string('debit_account');
            $table->string('credit_account');
            $table->string('description');
            $table->string('idempotency_key')->unique();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['currency', 'entry_type']);
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->restrictOnDelete();
            $table->foreignId('collection_id')->nullable()->constrained('collections')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('provider_reference')->nullable()->index();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('status')->index();
            $table->string('idempotency_key')->unique();
            $table->string('reason');
            $table->foreignId('requested_by_admin_id')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('financial_ledger');
        Schema::dropIfExists('commissions');
        Schema::dropIfExists('currency_conversions');
        Schema::dropIfExists('currency_quotes');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('settlements');
    }
};
