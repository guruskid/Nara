<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\PaymentProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StatusController extends Controller
{
    public function __invoke(): View
    {
        $database = $this->check(fn () => DB::select('select 1'));
        $cache = $this->check(function (): void {
            Cache::put('nara.status.probe', true, 30);
            if (Cache::get('nara.status.probe') !== true) {
                throw new \RuntimeException('Cache probe failed.');
            }
        });

        $providers = PaymentProvider::query()
            ->where('enabled', true)
            ->orderBy('priority')
            ->get()
            ->map(fn (PaymentProvider $provider): array => [
                'name' => $provider->name,
                'mode' => $provider->mode,
                'sandbox' => $provider->isSandbox(),
            ]);

        return view('public.status', [
            'database' => $database,
            'cache' => $cache,
            'providers' => $providers,
            'checkedAt' => now(),
        ]);
    }

    private function check(callable $probe): bool
    {
        try {
            $probe();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
