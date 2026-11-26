<?php

namespace Database\Seeders;

use App\Services\Payments\ProviderRegistry;
use Illuminate\Database\Seeder;

class ProviderSeeder extends Seeder
{
    public function run(): void
    {
        app(ProviderRegistry::class)->sync();
    }
}
