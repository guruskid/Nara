<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficiaries', function (Blueprint $table): void {
            $table->string('beneficiary_uuid', 36)->nullable()->index()->after('id');
            $table->string('full_name', 190)->nullable()->after('account_name');
            $table->text('email_encrypted')->nullable()->after('full_name');
            $table->string('email_hash', 64)->nullable()->index()->after('email_encrypted');
            $table->text('phone_encrypted')->nullable()->after('email_hash');
            $table->text('date_of_birth_encrypted')->nullable()->after('phone_encrypted');
            $table->string('beneficiary_type', 20)->default('individual')->after('date_of_birth_encrypted');
            $table->string('kyc_status', 20)->default('unverified')->index()->after('beneficiary_type');
            $table->string('risk_level', 20)->default('low')->index()->after('kyc_status');
            $table->unsignedSmallInteger('risk_score')->default(0)->after('risk_level');
            $table->string('sanctions_status', 20)->default('unscreened')->index()->after('risk_score');
            $table->timestamp('last_screened_at')->nullable()->after('sanctions_status');
            $table->timestamp('last_reviewed_at')->nullable()->after('last_screened_at');
            $table->string('status', 20)->default('active')->index()->after('last_reviewed_at');
        });

        Schema::create('beneficiary_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('beneficiary_id')->constrained('beneficiaries')->cascadeOnDelete();
            $table->string('bank_name');
            $table->string('bank_code', 20);
            $table->text('account_number_encrypted');
            $table->string('account_number_hash', 64);
            $table->string('account_number_last4', 4);
            $table->string('account_name');
            $table->string('verification_status', 20)->default('unverified');
            $table->string('provider_reference', 191)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['beneficiary_id', 'account_number_hash', 'bank_code'], 'beneficiary_account_unique');
            $table->index(['verification_status', 'is_primary']);
        });

        Schema::create('beneficiary_kyc_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('beneficiary_id')->constrained('beneficiaries')->cascadeOnDelete();
            $table->string('provider', 40)->default('manual');
            $table->string('provider_reference', 191)->nullable();
            $table->string('verification_type', 40)->default('identity');
            $table->string('verification_status', 20)->default('pending')->index();
            $table->string('full_name', 190)->nullable();
            $table->text('date_of_birth_encrypted')->nullable();
            $table->text('phone_encrypted')->nullable();
            $table->text('address_encrypted')->nullable();
            $table->string('id_type', 40)->nullable();
            $table->text('id_number_encrypted')->nullable();
            $table->string('document_path')->nullable();
            $table->string('document_mime', 100)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['beneficiary_id', 'verification_status']);
        });

        Schema::create('beneficiary_verification_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('beneficiary_id')->constrained('beneficiaries')->cascadeOnDelete();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();

            $table->index(['beneficiary_id', 'used_at']);
        });

        Schema::create('risk_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('beneficiary_id')->nullable()->constrained('beneficiaries')->nullOnDelete();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->unsignedSmallInteger('risk_score')->default(0);
            $table->string('risk_level', 20)->default('low');
            $table->json('triggered_rules');
            $table->string('assessment_result', 30)->default('normal');
            $table->timestamp('assessed_at')->nullable();
            $table->timestamps();

            $table->index(['beneficiary_id', 'assessed_at']);
            $table->index(['payment_order_id', 'assessed_at']);
        });

        Schema::create('settlement_holds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained('payment_orders')->cascadeOnDelete();
            $table->foreignId('beneficiary_id')->nullable()->constrained('beneficiaries')->nullOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->text('hold_reason');
            $table->string('hold_status', 20)->default('active')->index();
            $table->foreignId('created_by')->nullable();
            $table->foreignId('released_by')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->text('release_reason')->nullable();
            $table->timestamps();

            $table->index(['hold_status', 'created_at']);
            $table->index(['beneficiary_id', 'hold_status']);
        });

        Schema::create('compliance_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('administrator_id')->nullable();
            $table->foreignId('beneficiary_id')->nullable();
            $table->foreignId('payment_order_id')->nullable();
            $table->string('action', 80)->index();
            $table->json('previous_state')->nullable();
            $table->json('new_state')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['beneficiary_id', 'created_at']);
        });

        Schema::table('risk_alerts', function (Blueprint $table): void {
            $table->foreignId('beneficiary_id')->nullable()->after('payment_order_id')->index();
        });

        Schema::table('compliance_cases', function (Blueprint $table): void {
            $table->foreignId('beneficiary_id')->nullable()->after('payment_order_id')->index();
        });

        DB::table('beneficiaries')->orderBy('id')->each(function (object $beneficiary): void {
            $uuid = (string) Str::uuid();
            $fullName = $beneficiary->account_name ?: null;

            DB::table('beneficiaries')->where('id', $beneficiary->id)->update([
                'beneficiary_uuid' => $uuid,
                'full_name' => $fullName,
                'kyc_status' => $beneficiary->verification_status === 'verified' ? 'unverified' : 'unverified',
            ]);

            DB::table('beneficiary_bank_accounts')->insert([
                'beneficiary_id' => $beneficiary->id,
                'bank_name' => $beneficiary->bank_name,
                'bank_code' => $beneficiary->bank_code,
                'account_number_encrypted' => $beneficiary->account_number_encrypted,
                'account_number_hash' => $beneficiary->account_number_hash,
                'account_number_last4' => $beneficiary->account_number_last4,
                'account_name' => $beneficiary->account_name,
                'verification_status' => $beneficiary->verification_status,
                'provider_reference' => $beneficiary->verification_reference,
                'is_primary' => true,
                'verified_at' => $beneficiary->verified_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('compliance_cases', function (Blueprint $table): void {
            $table->dropColumn('beneficiary_id');
        });

        Schema::table('risk_alerts', function (Blueprint $table): void {
            $table->dropColumn('beneficiary_id');
        });

        Schema::dropIfExists('compliance_audit_logs');
        Schema::dropIfExists('settlement_holds');
        Schema::dropIfExists('risk_assessments');
        Schema::dropIfExists('beneficiary_verification_tokens');
        Schema::dropIfExists('beneficiary_kyc_records');
        Schema::dropIfExists('beneficiary_bank_accounts');

        Schema::table('beneficiaries', function (Blueprint $table): void {
            $table->dropColumn([
                'beneficiary_uuid', 'full_name', 'email_encrypted', 'email_hash', 'phone_encrypted',
                'date_of_birth_encrypted', 'beneficiary_type', 'kyc_status', 'risk_level',
                'risk_score', 'sanctions_status', 'last_screened_at', 'last_reviewed_at', 'status',
            ]);
        });
    }
};
