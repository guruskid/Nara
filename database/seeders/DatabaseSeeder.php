<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BankSeeder::class,
            CommissionRuleSeeder::class,
            ProviderSeeder::class,
            SettingSeeder::class,
            DisposableEmailDomainSeeder::class,
            AdminUserSeeder::class,
            ApiClientSeeder::class,
        ]);
    }
}
