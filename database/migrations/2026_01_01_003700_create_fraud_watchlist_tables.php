<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fraud_watchlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('beneficiary_id')->nullable()->constrained('beneficiaries')->nullOnDelete();
            $table->string('beneficiary_uuid', 36)->nullable()->index();
            $table->text('reason');
            $table->string('status', 20)->default('active')->index();
            $table->foreignId('confirmed_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->text('clear_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('fraud_watchlist_identities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fraud_watchlist_entry_id')->constrained('fraud_watchlist_entries')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('value_hash', 64);
            $table->string('label', 191)->nullable();
            $table->foreignId('blocked_identity_id')->nullable()->constrained('blocked_identities')->nullOnDelete();
            $table->timestamps();

            $table->unique(['fraud_watchlist_entry_id', 'type', 'value_hash'], 'fwi_entry_type_hash_unique');
            $table->index(['type', 'value_hash'], 'fwi_type_hash_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_watchlist_identities');
        Schema::dropIfExists('fraud_watchlist_entries');
    }
};
