<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compliance_cases', function (Blueprint $table): void {
            $table->foreignId('owner_admin_id')->nullable()->after('assigned_to_admin_id')->constrained('admin_users')->nullOnDelete();
            $table->timestamp('sla_due_at')->nullable()->after('status')->index();
            $table->string('referral_status', 30)->default('none')->after('sla_due_at');
            $table->unsignedBigInteger('recovery_amount_minor')->default(0)->after('referral_status');
            $table->timestamp('victim_contacted_at')->nullable()->after('recovery_amount_minor');
            $table->text('post_incident_notes')->nullable()->after('victim_contacted_at');
        });
    }

    public function down(): void
    {
        Schema::table('compliance_cases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('owner_admin_id');
            $table->dropColumn(['sla_due_at', 'referral_status', 'recovery_amount_minor', 'victim_contacted_at', 'post_incident_notes']);
        });
    }
};
