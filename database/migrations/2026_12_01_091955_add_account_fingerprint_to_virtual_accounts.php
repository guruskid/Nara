<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('virtual_accounts', function (Blueprint $table) {
            $table->string('account_number_hash', 64)->nullable()->after('account_number_last4');
            $table->unique(['provider', 'account_number_hash', 'currency', 'bank_code'], 'virtual_account_fingerprint_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('virtual_accounts', function (Blueprint $table) {
            $table->dropUnique('virtual_account_fingerprint_unique');
            $table->dropColumn('account_number_hash');
        });
    }
};
