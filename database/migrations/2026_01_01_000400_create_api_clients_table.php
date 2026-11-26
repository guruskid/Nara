<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_clients', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('key_prefix', 16)->index();
            $table->string('key_hash', 64)->unique();
            $table->string('environment', 16)->default('sandbox');
            $table->unsignedInteger('rate_limit_per_minute')->default(60);
            $table->boolean('active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->foreignId('api_client_id')->nullable()->after('beneficiary_id')->constrained('api_clients')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('api_client_id');
        });

        Schema::dropIfExists('api_clients');
    }
};
