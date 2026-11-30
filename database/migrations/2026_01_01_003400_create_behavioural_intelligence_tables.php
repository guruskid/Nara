<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('device_hash', 64)->unique();
            $table->string('ip_hash', 64)->nullable()->index();
            $table->string('user_agent_hash', 64)->nullable();
            $table->unsignedInteger('request_count')->default(0);
            $table->unsignedInteger('order_count')->default(0);
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('behavioural_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->string('device_hash', 64)->nullable()->index();
            $table->string('ip_hash', 64)->nullable();
            $table->unsignedSmallInteger('risk_score')->default(0);
            $table->string('risk_level', 20)->default('low');
            $table->json('triggered_rules');
            $table->timestamp('assessed_at')->nullable();
            $table->timestamps();

            $table->index(['risk_score', 'assessed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('behavioural_assessments');
        Schema::dropIfExists('device_profiles');
    }
};
