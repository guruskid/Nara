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
            $table->timestamp('retired_at')->nullable()->after('expired_at');
            $table->string('retirement_reason')->nullable()->after('retired_at');
            $table->string('account_number_fingerprint', 64)->nullable()->after('account_number_hash');
            $table->index(['provider', 'account_number_fingerprint'], 'virtual_accounts_fingerprint_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('virtual_accounts', function (Blueprint $table) {
            $table->dropIndex('virtual_accounts_fingerprint_index');
            $table->dropColumn([
                'retired_at',
                'retirement_reason',
                'account_number_fingerprint',
            ]);
        });
    }
};
