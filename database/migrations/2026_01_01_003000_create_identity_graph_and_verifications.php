<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficiaries', function (Blueprint $table): void {
            $table->string('phone_hash', 64)->nullable()->index()->after('phone_encrypted');
        });

        Schema::create('identity_links', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 80);
            $table->unsignedBigInteger('subject_id');
            $table->string('link_type', 30);
            $table->string('link_hash', 64);
            $table->string('label', 191)->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['link_type', 'link_hash', 'subject_type', 'subject_id'], 'identity_link_unique');
            $table->index(['link_type', 'link_hash']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('identity_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('beneficiary_id')->nullable()->constrained('beneficiaries')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('developer_live_request_id')->nullable()->constrained('developer_live_requests')->nullOnDelete();
            $table->string('verification_type', 40);
            $table->string('provider', 40)->default('review');
            $table->string('provider_reference', 191)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->json('result')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['beneficiary_id', 'verification_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_verifications');

        Schema::dropIfExists('identity_links');

        Schema::table('beneficiaries', function (Blueprint $table): void {
            $table->dropColumn('phone_hash');
        });
    }
};
