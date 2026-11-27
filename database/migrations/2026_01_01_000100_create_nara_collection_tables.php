<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('collection_currency', 3)->nullable();
            $table->string('settlement_currency', 3)->default('NGN');
            $table->string('transaction_type')->default('collection');
            $table->string('type')->default('percentage');
            $table->unsignedInteger('percentage_basis_points')->default(0);
            $table->unsignedBigInteger('fixed_amount_minor')->default(0);
            $table->unsignedBigInteger('min_commission_minor')->default(0);
            $table->unsignedBigInteger('max_commission_minor')->nullable();
            $table->unsignedInteger('provider_fee_basis_points')->default(0);
            $table->unsignedSmallInteger('priority')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamp('effective_from')->nullable();
            $table->timestamp('effective_to')->nullable();
            $table->timestamps();

            $table->index(['settlement_currency', 'collection_currency', 'active'], 'commission_rules_lookup_index');
        });

        Schema::create('banks', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 20);
            $table->string('country', 2)->default('NG');
            $table->string('currency', 3)->default('NGN');
            $table->string('provider_slug')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['country', 'code']);
            $table->index(['currency', 'active']);
        });

        Schema::create('beneficiaries', function (Blueprint $table): void {
            $table->id();
            $table->string('bank_name');
            $table->string('bank_code', 20);
            $table->text('account_number_encrypted');
            $table->string('account_number_hash', 64);
            $table->string('account_number_last4', 4);
            $table->string('account_name');
            $table->string('country', 2)->default('NG');
            $table->string('currency', 3)->default('NGN');
            $table->string('verification_status')->default('unverified');
            $table->string('verification_provider')->nullable();
            $table->string('verification_reference')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['account_number_hash', 'bank_code', 'country', 'currency'], 'beneficiary_account_unique');
            $table->index('verification_status');
        });

        Schema::create('payment_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('public_reference', 40)->unique();
            $table->string('public_token_hash', 64)->unique();
            $table->text('public_token_encrypted');
            $table->string('secure_token_hash', 64)->unique();
            $table->string('collection_currency', 3);
            $table->unsignedBigInteger('collection_amount_minor')->nullable();
            $table->decimal('collection_amount', 20, 2)->nullable();
            $table->boolean('is_open_amount')->default(false)->index();
            $table->string('settlement_currency', 3)->default('NGN');
            $table->unsignedBigInteger('settlement_amount_minor')->nullable();
            $table->decimal('settlement_amount', 20, 2)->nullable();
            $table->decimal('exchange_rate', 24, 12)->nullable();
            $table->foreignId('beneficiary_id')->constrained('beneficiaries')->restrictOnDelete();
            $table->string('payment_provider');
            $table->string('provider_reference')->nullable()->index();
            $table->unsignedBigInteger('commission_amount_minor')->default(0);
            $table->string('commission_currency', 3)->default('NGN');
            $table->unsignedBigInteger('provider_fee_minor')->default(0);
            $table->string('provider_fee_currency', 3)->default('NGN');
            $table->unsignedBigInteger('net_settlement_amount_minor')->nullable();
            $table->foreignId('commission_rule_id')->nullable()->constrained('commission_rules')->nullOnDelete();
            $table->json('commission_snapshot')->nullable();
            $table->string('status')->index();
            $table->boolean('requires_review')->default(false)->index();
            $table->string('creator_name');
            $table->text('creator_email_encrypted')->nullable();
            $table->string('creator_email_hash', 64)->nullable()->index();
            $table->text('creator_phone_encrypted')->nullable();
            $table->timestamp('payment_expires_at')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->text('customer_note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['collection_currency', 'status']);
            $table->index('created_at');
        });

        Schema::create('virtual_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('provider_reference', 191);
            $table->text('account_number_encrypted');
            $table->string('account_number_last4', 4);
            $table->string('account_name');
            $table->string('bank_name');
            $table->string('bank_code', 20)->nullable();
            $table->string('currency', 3);
            $table->unsignedBigInteger('expected_amount_minor')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->json('payment_instructions')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_reference']);
            $table->index(['payment_order_id', 'status']);
        });

        Schema::create('payment_order_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->cascadeOnDelete();
            $table->string('event_type')->index();
            $table->string('description');
            $table->string('actor_type')->default('system');
            $table->string('actor_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['payment_order_id', 'occurred_at']);
        });

        Schema::create('collections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->restrictOnDelete();
            $table->string('provider', 40);
            $table->string('provider_transaction_id', 191);
            $table->string('provider_reference')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->decimal('amount', 20, 2);
            $table->string('currency', 3);
            $table->string('transaction_reference');
            $table->string('status')->index();
            $table->timestamp('paid_at')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_transaction_id'], 'collection_provider_txn_unique');
            $table->index(['payment_order_id', 'status']);
        });

        Schema::create('collection_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('provider_reference')->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('status');
            $table->string('failure_reason')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['payment_order_id', 'created_at']);
            $table->index('provider_reference');
        });

        Schema::create('provider_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('type');
            $table->string('provider_reference')->nullable()->index();
            $table->string('provider_transaction_id')->nullable();
            $table->string('status');
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('idempotency_key')->unique();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamps();

            $table->index(['provider', 'provider_transaction_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_transactions');
        Schema::dropIfExists('collection_attempts');
        Schema::dropIfExists('collections');
        Schema::dropIfExists('payment_order_events');
        Schema::dropIfExists('virtual_accounts');
        Schema::dropIfExists('payment_orders');
        Schema::dropIfExists('beneficiaries');
        Schema::dropIfExists('banks');
        Schema::dropIfExists('commission_rules');
    }
};
