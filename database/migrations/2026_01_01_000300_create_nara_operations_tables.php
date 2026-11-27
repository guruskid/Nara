<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('driver');
            $table->boolean('enabled')->default(false);
            $table->string('mode')->default('sandbox');
            $table->json('capabilities')->nullable();
            $table->boolean('supports_usd')->default(false);
            $table->json('collection_currencies')->nullable();
            $table->unsignedSmallInteger('priority')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('provider_configurations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_provider_id')->constrained('payment_providers')->cascadeOnDelete();
            $table->string('key');
            $table->text('value')->nullable();
            $table->string('env_key')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['payment_provider_id', 'key']);
        });

        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 40);
            $table->string('event_id')->nullable();
            $table->string('event_type')->nullable();
            $table->string('idempotency_key')->unique();
            $table->string('status')->index();
            $table->boolean('signature_valid')->default(false);
            $table->json('headers')->nullable();
            $table->json('payload')->nullable();
            $table->string('failure_reason')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'event_type']);
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->string('channel');
            $table->text('recipient');
            $table->string('template');
            $table->string('status')->default('pending');
            $table->json('payload')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->string('type')->default('string');
            $table->string('group')->default('general');
            $table->string('label');
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false);
            $table->foreignId('updated_by_admin_id')->nullable();
            $table->timestamps();

            $table->index('group');
        });

        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('read_only');
            $table->text('mfa_secret_encrypted')->nullable();
            $table->boolean('mfa_enabled')->default(false);
            $table->text('mfa_recovery_codes_encrypted')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('action')->index();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('description');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('admin_users');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('provider_configurations');
        Schema::dropIfExists('payment_providers');
    }
};
