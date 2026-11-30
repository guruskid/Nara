<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_clients', function (Blueprint $table): void {
            $table->json('scopes')->nullable()->after('environment');
            $table->json('allowed_ips')->nullable()->after('scopes');
            $table->timestamp('expires_at')->nullable()->after('active');
        });
    }

    public function down(): void
    {
        Schema::table('api_clients', function (Blueprint $table): void {
            $table->dropColumn(['scopes', 'allowed_ips', 'expires_at']);
        });
    }
};
