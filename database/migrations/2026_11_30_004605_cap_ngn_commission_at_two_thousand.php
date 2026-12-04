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
        DB::table('commission_rules')
            ->where('name', 'NGN collection — 1%')
            ->where('collection_currency', 'NGN')
            ->where('settlement_currency', 'NGN')
            ->where('transaction_type', 'collection')
            ->whereNull('max_commission_minor')
            ->update(['max_commission_minor' => 200000]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('commission_rules')
            ->where('name', 'NGN collection — 1%')
            ->where('collection_currency', 'NGN')
            ->where('settlement_currency', 'NGN')
            ->where('transaction_type', 'collection')
            ->where('max_commission_minor', 200000)
            ->update(['max_commission_minor' => null]);
    }
};
