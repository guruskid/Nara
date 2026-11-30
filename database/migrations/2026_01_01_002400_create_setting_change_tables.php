<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setting_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->json('changes');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by_admin_id')->constrained('admin_users')->cascadeOnDelete();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('setting_change_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administrator_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('key', 191)->index();
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->string('source', 40)->default('admin');
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['key', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setting_change_logs');
        Schema::dropIfExists('setting_change_requests');
    }
};
