<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('mfa_secret_encrypted')->nullable();
            $table->boolean('mfa_enabled')->default(false);
            $table->text('mfa_recovery_codes_encrypted')->nullable();
            $table->timestamp('mfa_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['mfa_secret_encrypted', 'mfa_enabled', 'mfa_recovery_codes_encrypted', 'mfa_confirmed_at']);
        });
    }
};
