<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_users', function (Blueprint $table): void {
            $table->boolean('mfa_email_enabled')->default(false)->after('mfa_enabled');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('mfa_email_enabled')->default(false)->after('mfa_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('admin_users', function (Blueprint $table): void {
            $table->dropColumn('mfa_email_enabled');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('mfa_email_enabled');
        });
    }
};
