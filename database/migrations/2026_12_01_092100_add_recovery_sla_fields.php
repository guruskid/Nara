<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_recoveries', function (Blueprint $table): void {
            $table->timestamp('sla_due_at')->nullable()->after('status')->index();
            $table->timestamp('last_alerted_at')->nullable()->after('sla_due_at');
        });
    }

    public function down(): void
    {
        Schema::table('payment_recoveries', function (Blueprint $table): void {
            $table->dropIndex(['sla_due_at']);
            $table->dropColumn(['sla_due_at', 'last_alerted_at']);
        });
    }
};
