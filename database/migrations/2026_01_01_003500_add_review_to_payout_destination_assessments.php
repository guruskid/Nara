<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_destination_assessments', function (Blueprint $table): void {
            $table->string('review_status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payout_destination_assessments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by_admin_id');
            $table->dropColumn(['review_status', 'reviewed_at', 'review_note']);
        });
    }
};
