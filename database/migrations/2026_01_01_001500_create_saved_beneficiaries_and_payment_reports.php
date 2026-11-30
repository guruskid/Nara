<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_beneficiaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('bank_code', 20);
            $table->string('bank_name');
            $table->text('account_number_encrypted');
            $table->string('account_number_hash', 64);
            $table->string('account_number_last4', 4);
            $table->string('account_name');
            $table->string('country', 2)->default('NG');
            $table->string('currency', 3)->default('NGN');
            $table->timestamps();

            $table->unique(['user_id', 'account_number_hash', 'bank_code'], 'saved_beneficiary_unique');
        });

        Schema::create('payment_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->cascadeOnDelete();
            $table->string('reason', 40);
            $table->text('message');
            $table->string('reporter_email', 190)->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by_admin_id')->nullable();
            $table->timestamps();

            $table->index(['payment_order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reports');
        Schema::dropIfExists('saved_beneficiaries');
    }
};
