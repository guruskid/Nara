<?php

namespace App\Console\Commands;

use App\Models\DeveloperLiveDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PruneKycDocuments extends Command
{
    protected $signature = 'nara:prune-kyc-documents {--days=365 : Delete KYC documents older than this} {--force : Actually delete files and rows}';

    protected $description = 'Delete retained KYC/KYB documents for completed live-access requests';

    public function handle(): int
    {
        $days = max(30, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $documents = DeveloperLiveDocument::query()
            ->where('created_at', '<', $cutoff)
            ->whereHas('liveRequest', fn ($query) => $query->whereIn('status', ['approved', 'rejected']))
            ->get();

        if (! $this->option('force')) {
            $this->info("Would delete {$documents->count()} KYC document(s) older than {$days} days. Re-run with --force to apply.");

            return self::SUCCESS;
        }

        $deleted = 0;

        foreach ($documents as $document) {
            if ($document->path !== '') {
                Storage::disk('local')->delete($document->path);
            }

            $document->delete();
            $deleted++;
        }

        Log::info('KYC document retention run completed', ['deleted' => $deleted, 'days' => $days]);

        $this->info("Deleted {$deleted} KYC document(s).");

        return self::SUCCESS;
    }
}
