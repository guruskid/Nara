<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('beneficiaries', 'phone_verified_at')) {
            Schema::table('beneficiaries', function (Blueprint $table): void {
                $table->dropColumn('phone_verified_at');
            });
        }
    }

    public function down(): void
    {
        Schema::table('beneficiaries', function (Blueprint $table): void {
            $table->timestamp('phone_verified_at')->nullable()->after('phone_hash');
        });
    }
};
