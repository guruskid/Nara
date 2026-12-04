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
        Schema::table('payment_orders', function (Blueprint $table) {
            $table->timestamp('expiry_notice_sent_at')->nullable()->after('expiry_reminder_sent_at');
            $table->timestamp('archived_at')->nullable()->after('cancelled_at');
            $table->string('archive_reason')->nullable()->after('archived_at');
            $table->unsignedSmallInteger('extension_count')->default(0)->after('archive_reason');
            $table->timestamp('last_extended_at')->nullable()->after('extension_count');
            $table->index(['status', 'payment_expires_at'], 'payment_orders_status_expiry_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payment_orders', function (Blueprint $table) {
            $table->dropIndex('payment_orders_status_expiry_index');
            $table->dropColumn([
                'expiry_notice_sent_at',
                'archived_at',
                'archive_reason',
                'extension_count',
                'last_extended_at',
            ]);
        });
    }
};
