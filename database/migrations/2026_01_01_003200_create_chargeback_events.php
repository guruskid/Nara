<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chargeback_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 40);
            $table->string('idempotency_key', 191)->unique();
            $table->string('event_type', 60);
            $table->json('payload');
            $table->string('status', 20)->default('received')->index();
            $table->text('failure_reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chargeback_events');
    }
};
