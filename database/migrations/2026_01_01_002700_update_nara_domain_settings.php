<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        DB::table('system_settings')
            ->where('key', 'support_email')
            ->where('value', 'like', '%getnara.com%')
            ->update([
                'value' => json_encode('support@usenara.ng'),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Domain change is not reversed automatically.
    }
};
