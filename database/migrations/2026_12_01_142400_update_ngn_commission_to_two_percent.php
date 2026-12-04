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
            ->where('collection_currency', 'NGN')
            ->where('settlement_currency', 'NGN')
            ->where('transaction_type', 'collection')
            ->where(function ($query): void {
                $query->where('name', 'NGN collection — 1%')
                    ->orWhere('name', 'NGN collection — 2% capped at ₦5,000');
            })
            ->update([
                'name' => 'NGN collection — 2% capped at ₦5,000',
                'percentage_basis_points' => 200,
                'max_commission_minor' => 500000,
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('commission_rules')
            ->where('name', 'NGN collection — 2% capped at ₦5,000')
            ->where('collection_currency', 'NGN')
            ->where('settlement_currency', 'NGN')
            ->where('transaction_type', 'collection')
            ->update([
                'name' => 'NGN collection — 1%',
                'percentage_basis_points' => 100,
                'max_commission_minor' => 200000,
            ]);
    }
};
