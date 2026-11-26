<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('live_access_status')->default('not_requested')->index();
            $table->timestamp('live_access_approved_at')->nullable();
            $table->text('live_access_rejection_reason')->nullable();
        });

        Schema::create('developer_live_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status')->default('pending')->index();
            $table->string('legal_name');
            $table->string('business_type');
            $table->string('country', 2);
            $table->string('website')->nullable();
            $table->text('registration_number_encrypted')->nullable();
            $table->text('tax_id_encrypted')->nullable();
            $table->string('representative_name');
            $table->text('representative_phone_encrypted')->nullable();
            $table->unsignedBigInteger('expected_monthly_volume_minor')->nullable();
            $table->string('volume_currency', 3)->nullable();
            $table->json('currencies')->nullable();
            $table->text('use_case');
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('developer_live_requests');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['live_access_status', 'live_access_approved_at', 'live_access_rejection_reason']);
        });
    }
};
