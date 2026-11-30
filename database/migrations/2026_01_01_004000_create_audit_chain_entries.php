<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_chain_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sequence')->unique();
            $table->string('source', 40);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->char('payload_hash', 64);
            $table->char('previous_hash', 64)->nullable();
            $table->char('chain_hash', 64)->unique();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['source', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_chain_entries');
    }
};
