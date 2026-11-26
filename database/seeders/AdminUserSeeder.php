<?php

namespace Database\Seeders;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) env('NARA_ADMIN_EMAIL', 'admin@getnara.com');
        $password = (string) env('NARA_ADMIN_PASSWORD', '');

        if ($password === '') {
            if (app()->environment('production')) {
                $this->command?->warn('NARA_ADMIN_PASSWORD is not set. No production administrator was created.');

                return;
            }

            $password = 'NaraAdmin!2026';
            $this->command?->warn("Local admin created: {$email} / {$password}. Change this immediately outside local development.");
        }

        AdminUser::updateOrCreate(
            ['email' => $email],
            [
                'name' => (string) env('NARA_ADMIN_NAME', 'NARA Administrator'),
                'password' => $password,
                'role' => AdminRole::SuperAdmin->value,
                'is_active' => true,
                'mfa_enabled' => false,
            ],
        );

        $this->command?->info('Administrator ensured: '.$email);
    }
}
