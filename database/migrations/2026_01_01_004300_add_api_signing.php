<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_clients', function (Blueprint $table): void {
            $table->text('signing_secret_encrypted')->nullable()->after('key_hash');
            $table->boolean('require_request_signing')->default(false)->after('signing_secret_encrypted');
        });
    }

    public function down(): void
    {
        Schema::table('api_clients', function (Blueprint $table): void {
            $table->dropColumn(['signing_secret_encrypted', 'require_request_signing']);
        });
    }
};
