<?php

namespace App\Console\Commands;

use App\Services\Settlements\LedgerIntegrityService;
use Illuminate\Console\Command;

class VerifyLedger extends Command
{
    protected $signature = 'nara:verify-ledger';

    protected $description = 'Verify that every ledger entry and currency total is balanced';

    public function handle(LedgerIntegrityService $ledger): int
    {
        $result = $ledger->verify();

        if ($result['valid']) {
            $this->info('Ledger balanced. Checked '.$result['entries'].' entries.');

            return self::SUCCESS;
        }

        $this->error('Ledger is not balanced.');
        $this->line('Unbalanced entry IDs: '.implode(', ', $result['unbalanced_entries']));
        $this->line('Imbalanced currencies: '.implode(', ', $result['imbalanced_currencies']));

        return self::FAILURE;
    }
}
