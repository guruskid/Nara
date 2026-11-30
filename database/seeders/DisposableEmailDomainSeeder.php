<?php

namespace Database\Seeders;

use App\Models\DisposableEmailDomain;
use Illuminate\Database\Seeder;

class DisposableEmailDomainSeeder extends Seeder
{
    public function run(): void
    {
        foreach ((array) config('email_intelligence.disposable_domains', []) as $domain) {
            $domain = mb_strtolower(trim((string) $domain));

            if ($domain === '') {
                continue;
            }

            DisposableEmailDomain::query()->firstOrCreate(
                ['domain' => $domain],
                ['active' => true, 'source' => 'config'],
            );
        }
    }
}
