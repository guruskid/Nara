<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditChainService;
use Illuminate\Console\Command;

class VerifyAuditChain extends Command
{
    protected $signature = 'nara:verify-audit-chain';

    protected $description = 'Verify the hash chain of compliance and admin audit entries';

    public function handle(AuditChainService $chain): int
    {
        $result = $chain->verify();

        if ($result['valid']) {
            $this->info('Audit chain valid. Checked '.$result['checked'].' entries.');

            return self::SUCCESS;
        }

        $this->error('Audit chain broken at sequence '.$result['broken_at'].'. Checked '.$result['checked'].' entries.');

        return self::FAILURE;
    }
}
