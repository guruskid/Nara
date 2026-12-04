<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("UPDATE system_settings SET value = '5000000' WHERE `key` = 'beneficiary_kyc_threshold_NGN_minor' AND CAST(value AS CHAR) = '50000000'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("UPDATE system_settings SET value = '50000000' WHERE `key` = 'beneficiary_kyc_threshold_NGN_minor' AND CAST(value AS CHAR) = '5000000'");
    }
};
