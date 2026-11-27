<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->text('payer_email_encrypted')->nullable()->after('creator_phone_encrypted');
            $table->string('payer_email_hash', 64)->nullable()->index()->after('payer_email_encrypted');
            $table->timestamp('expiry_reminder_sent_at')->nullable()->after('payment_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->dropColumn(['payer_email_encrypted', 'payer_email_hash', 'expiry_reminder_sent_at']);
        });
    }
};
