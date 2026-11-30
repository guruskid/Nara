<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disposable_email_domains', function (Blueprint $table): void {
            $table->id();
            $table->string('domain', 190)->unique();
            $table->boolean('active')->default(true)->index();
            $table->string('source', 20)->default('admin');
            $table->text('notes')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disposable_email_domains');
    }
};
