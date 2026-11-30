<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->foreignId('requested_by_user_id')
                ->nullable()
                ->after('requested_by_admin_id')
                ->constrained('users')
                ->nullOnDelete();
        });

        Schema::table('payment_reports', function (Blueprint $table): void {
            $table->text('admin_reply')->nullable()->after('message');
            $table->timestamp('replied_at')->nullable()->after('resolved_at');
            $table->foreignId('replied_by_admin_id')->nullable()->after('resolved_by_admin_id');
        });

        Schema::table('organisations', function (Blueprint $table): void {
            $table->string('brand_name')->nullable()->after('name');
            $table->string('brand_color', 7)->nullable()->after('brand_name');
        });

        Schema::create('organisation_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->string('email', 191)->index();
            $table->string('role', 20)->default('developer');
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['organisation_id', 'accepted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_invitations');

        Schema::table('organisations', function (Blueprint $table): void {
            $table->dropColumn(['brand_name', 'brand_color']);
        });

        Schema::table('payment_reports', function (Blueprint $table): void {
            $table->dropColumn(['admin_reply', 'replied_at', 'replied_by_admin_id']);
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('requested_by_user_id');
        });
    }
};
