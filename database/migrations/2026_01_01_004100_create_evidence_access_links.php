<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidence_access_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_request_id')->constrained('legal_requests')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('recipient_name', 190);
            $table->string('recipient_agency', 190)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('last_accessed_at')->nullable();
            $table->unsignedInteger('access_count')->default(0);
            $table->timestamp('revoked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_access_links');
    }
};
