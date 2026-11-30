<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->string('risk_status', 20)->default('clear')->index()->after('requires_review');
            $table->unsignedSmallInteger('risk_score')->default(0)->after('risk_status');
            $table->timestamp('risk_hold_until')->nullable()->after('risk_score');
            $table->text('risk_reason')->nullable()->after('risk_hold_until');
            $table->string('device_hash', 64)->nullable()->index()->after('risk_reason');
        });

        Schema::create('risk_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->string('type', 50)->index();
            $table->string('severity', 20)->default('medium');
            $table->string('status', 20)->default('open')->index();
            $table->unsignedSmallInteger('score')->default(0);
            $table->json('reasons');
            $table->json('metadata')->nullable();
            $table->foreignId('assigned_to_admin_id')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('blocked_identities', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 30);
            $table->string('value_hash', 64);
            $table->string('label', 120)->nullable();
            $table->text('reason');
            $table->boolean('active')->default(true);
            $table->foreignId('created_by_admin_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['type', 'value_hash']);
            $table->index(['type', 'active']);
        });

        Schema::create('compliance_cases', function (Blueprint $table): void {
            $table->id();
            $table->string('case_number', 40)->unique();
            $table->string('type', 30)->index();
            $table->string('status', 20)->default('open')->index();
            $table->string('severity', 20)->default('medium');
            $table->foreignId('payment_order_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('developer_live_request_id')->nullable();
            $table->string('summary', 255);
            $table->text('narrative')->nullable();
            $table->foreignId('assigned_to_admin_id')->nullable();
            $table->timestamp('filed_at')->nullable();
            $table->string('filing_reference', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('compliance_screenings', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_name', 190)->nullable();
            $table->string('provider', 40)->default('manual');
            $table->string('status', 30)->default('unscreened')->index();
            $table->unsignedSmallInteger('match_count')->default(0);
            $table->json('results')->nullable();
            $table->timestamp('screened_at')->nullable();
            $table->timestamp('next_screen_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('dual_approvals', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 40);
            $table->string('subject_type', 100);
            $table->unsignedBigInteger('subject_id');
            $table->json('payload');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by_admin_id');
            $table->foreignId('approved_by_admin_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dual_approvals');
        Schema::dropIfExists('compliance_screenings');
        Schema::dropIfExists('compliance_cases');
        Schema::dropIfExists('blocked_identities');
        Schema::dropIfExists('risk_alerts');

        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->dropColumn(['risk_status', 'risk_score', 'risk_hold_until', 'risk_reason', 'device_hash']);
        });
    }
};
