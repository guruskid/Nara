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
        Schema::create('organisations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug', 191)->unique();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('organisation_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 20)->default('developer');
            $table->timestamps();

            $table->unique(['organisation_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::table('api_clients', function (Blueprint $table): void {
            $table->foreignId('organisation_id')
                ->nullable()
                ->after('user_id')
                ->constrained('organisations')
                ->nullOnDelete();
        });

        DB::table('users')
            ->where('role', 'developer')
            ->orderBy('id')
            ->each(function (object $user): void {
                $name = trim((string) ($user->company_name ?: $user->name)) ?: 'Developer';
                $slug = Str::slug($name);

                if ($slug === '') {
                    $slug = 'developer';
                }

                $organisationId = DB::table('organisations')->insertGetId([
                    'name' => $name,
                    'slug' => $slug.'-'.$user->id,
                    'owner_user_id' => $user->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('organisation_members')->insert([
                    'organisation_id' => $organisationId,
                    'user_id' => $user->id,
                    'role' => 'owner',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('api_clients')
                    ->where('user_id', $user->id)
                    ->whereNull('organisation_id')
                    ->update(['organisation_id' => $organisationId]);
            });
    }

    public function down(): void
    {
        Schema::table('api_clients', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('organisation_id');
        });

        Schema::dropIfExists('organisation_members');
        Schema::dropIfExists('organisations');
    }
};
