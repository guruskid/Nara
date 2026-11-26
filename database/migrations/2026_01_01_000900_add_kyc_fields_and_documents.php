<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('developer_live_requests', function (Blueprint $table): void {
            $table->string('representative_role')->nullable()->after('representative_name');
            $table->string('representative_email')->nullable()->after('representative_role');
            $table->string('representative_id_type')->nullable()->after('representative_email');
            $table->text('representative_id_number_encrypted')->nullable()->after('representative_id_type');
        });

        Schema::create('developer_live_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('developer_live_request_id')->constrained('developer_live_requests')->cascadeOnDelete();
            $table->string('type');
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();

            $table->index(['developer_live_request_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('developer_live_documents');

        Schema::table('developer_live_requests', function (Blueprint $table): void {
            $table->dropColumn([
                'representative_role',
                'representative_email',
                'representative_id_type',
                'representative_id_number_encrypted',
            ]);
        });
    }
};
