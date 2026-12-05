<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\ProviderCapability;
use App\Models\VirtualAccount;
use App\Services\Payments\PaymentProviderManager;
use Illuminate\Console\Command;

class AuditVirtualAccounts extends Command
{
    protected $signature = 'nara:audit-virtual-accounts {--repair : Close expired unpaid accounts and mark them expired}';

    protected $description = 'Check active virtual-account fingerprints and expiry integrity';

    public function handle(PaymentProviderManager $providers): int
    {
        if ($this->option('repair')) {
            $repaired = 0;

            VirtualAccount::query()
                ->where(function ($query): void {
                    $query->whereNull('account_number_hash')
                        ->orWhereNull('account_number_fingerprint');
                })
                ->get()
                ->each(function (VirtualAccount $account) use (&$repaired): void {
                    $hash = $account->account_number_hash ?: hash('sha256', implode('|', [
                        $account->provider,
                        (string) $account->bank_code,
                        $account->currency->value,
                        $account->accountNumber(),
                    ]));

                    $fingerprint = $account->account_number_fingerprint ?: VirtualAccount::fingerprintFor(
                        $account->provider,
                        $account->currency->value,
                        $account->accountNumber(),
                    );

                    $collision = VirtualAccount::query()
                        ->where('id', '!=', $account->id)
                        ->where(function ($query) use ($hash, $fingerprint): void {
                            $query->where('account_number_hash', $hash)
                                ->orWhere('account_number_fingerprint', $fingerprint);
                        })
                        ->exists();

                    if ($collision) {
                        $this->error('Fingerprint collision detected for virtual account #'.$account->id.'; allocation remains blocked.');

                        return;
                    }

                    $account->update([
                        'account_number_hash' => $hash,
                        'account_number_fingerprint' => $fingerprint,
                    ]);
                    $repaired++;
                });

            VirtualAccount::query()
                ->with('order')
                ->where('status', 'active')
                ->where(function ($query): void {
                    $query->where('expires_at', '<', now())
                        ->orWhereHas('order', function ($order): void {
                            $order->whereNull('paid_at')
                                ->where(function ($inner): void {
                                    $inner->whereIn('status', [
                                        OrderStatus::Cancelled->value,
                                        OrderStatus::Failed->value,
                                    ])->orWhereNotNull('archived_at');
                                });
                        });
                })
                ->get()
                ->each(function (VirtualAccount $account) use ($providers, &$repaired): void {
                    try {
                        $provider = $providers->driver($account->provider);

                        if ($provider->capabilities()->supports(ProviderCapability::ExpireVirtualAccount)) {
                            $provider->expireVirtualAccount($account);
                        }
                    } catch (\Throwable $exception) {
                        $this->warn('Provider close failed for account #'.$account->id.': '.$exception->getMessage());
                    }

                    $account->update([
                        'status' => 'retired',
                        'expired_at' => $account->expired_at ?? now(),
                        'retired_at' => now(),
                        'retirement_reason' => 'legacy_audit_repair',
                    ]);
                    $repaired++;
                });

            $this->info('Repaired '.$repaired.' expired virtual account(s).');
        }

        $active = VirtualAccount::query()->where('status', 'active');
        $missingFingerprints = VirtualAccount::query()
            ->where(function ($query): void {
                $query->whereNull('account_number_hash')
                    ->orWhereNull('account_number_fingerprint');
            })
            ->count();
        $expiredActive = (clone $active)->whereNotNull('expires_at')->where('expires_at', '<', now())->count();
        $duplicates = VirtualAccount::query()
            ->select('provider', 'account_number_hash', 'currency', 'bank_code')
            ->where('status', 'active')
            ->whereNotNull('account_number_hash')
            ->groupBy('provider', 'account_number_hash', 'currency', 'bank_code')
            ->havingRaw('COUNT(*) > 1')
            ->count();

        $this->line('Active virtual accounts: '.$active->count());
        $this->line('Missing fingerprints: '.$missingFingerprints);
        $this->line('Expired but active: '.$expiredActive);
        $this->line('Duplicate fingerprints: '.$duplicates);

        if ($duplicates > 0 || $expiredActive > 0) {
            $this->error('Virtual-account integrity exceptions detected.');

            return self::FAILURE;
        }

        if ($missingFingerprints > 0) {
            $this->warn('Legacy accounts need a provider-side fingerprint backfill before live allocation.');
        }

        return self::SUCCESS;
    }
}
