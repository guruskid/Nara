<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_domain_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('domain', 190)->unique();
            $table->unsignedInteger('order_count')->default(0);
            $table->unsignedInteger('address_count')->default(0);
            $table->unsignedInteger('beneficiary_count')->default(0);
            $table->boolean('is_disposable')->default(false);
            $table->boolean('is_free')->default(false);
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('email_domain_addresses', function (Blueprint $table): void {
            $table->id();
            $table->string('domain', 190)->index();
            $table->string('email_hash', 64);
            $table->foreignId('beneficiary_id')->nullable()->constrained('beneficiaries')->nullOnDelete();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['domain', 'email_hash'], 'eda_domain_email_unique');
        });

        Schema::create('email_domain_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->cascadeOnDelete();
            $table->foreignId('beneficiary_id')->nullable()->constrained('beneficiaries')->nullOnDelete();
            $table->string('email_hash', 64)->nullable()->index();
            $table->string('domain', 190)->nullable()->index();
            $table->unsignedSmallInteger('risk_score')->default(0);
            $table->string('risk_level', 20)->default('low');
            $table->json('triggered_rules');
            $table->timestamp('assessed_at')->nullable();
            $table->timestamps();

            $table->index(['payment_order_id', 'assessed_at'], 'eda_order_assessed_idx');
            $table->index(['risk_score', 'assessed_at'], 'eda_score_assessed_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_domain_assessments');
        Schema::dropIfExists('email_domain_addresses');
        Schema::dropIfExists('email_domain_profiles');
    }
};
