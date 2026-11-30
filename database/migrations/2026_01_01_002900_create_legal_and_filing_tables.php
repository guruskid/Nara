<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->string('agency', 120);
            $table->string('agency_case_number', 120)->nullable();
            $table->string('requester_name', 160)->nullable();
            $table->string('requester_email', 190)->nullable();
            $table->string('request_type', 40)->default('preservation');
            $table->text('legal_basis');
            $table->string('status', 20)->default('received')->index();
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->foreignId('beneficiary_id')->nullable()->constrained('beneficiaries')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('preservation_started_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by_admin_id')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('legal_holds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_request_id')->nullable()->constrained('legal_requests')->nullOnDelete();
            $table->string('subject_type', 80);
            $table->unsignedBigInteger('subject_id');
            $table->text('reason');
            $table->string('status', 20)->default('active')->index();
            $table->foreignId('placed_by_admin_id')->nullable();
            $table->foreignId('released_by_admin_id')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id', 'status']);
        });

        Schema::create('evidence_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_request_id')->constrained('legal_requests')->cascadeOnDelete();
            $table->foreignId('exported_by_admin_id')->nullable();
            $table->string('format', 20)->default('json');
            $table->string('file_hash', 64);
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });

        Schema::create('sar_filings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('compliance_case_id')->nullable()->constrained('compliance_cases')->nullOnDelete();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->foreignId('beneficiary_id')->nullable()->constrained('beneficiaries')->nullOnDelete();
            $table->string('filing_type', 20)->default('str');
            $table->string('status', 20)->default('draft')->index();
            $table->text('narrative');
            $table->json('subject_snapshot')->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->string('currency', 3)->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('reference', 100)->nullable();
            $table->foreignId('submitted_by_admin_id')->nullable();
            $table->foreignId('reviewed_by_admin_id')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_at']);
            $table->index(['filing_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sar_filings');
        Schema::dropIfExists('evidence_exports');
        Schema::dropIfExists('legal_holds');
        Schema::dropIfExists('legal_requests');
    }
};
