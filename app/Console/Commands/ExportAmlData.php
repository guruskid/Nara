<?php

namespace App\Console\Commands;

use App\Models\ComplianceCase;
use App\Models\SarFiling;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ExportAmlData extends Command
{
    protected $signature = 'nara:export-aml {--days=30 : Export records created in this period} {--path= : Destination CSV path}';

    protected $description = 'Export compliance cases and SAR/STR filings to a CSV file for AML review';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $since = now()->subDays($days);

        $path = (string) $this->option('path');

        if ($path === '') {
            $path = storage_path('app/aml/aml-export-'.now()->format('Ymd-His').'.csv');
        }

        File::ensureDirectoryExists(dirname($path));

        $handle = fopen($path, 'wb');

        if ($handle === false) {
            $this->error('Could not open '.$path.' for writing.');

            return self::FAILURE;
        }

        fputcsv($handle, [
            'record_type', 'reference', 'case_number', 'type', 'status', 'severity',
            'referral_status', 'amount_minor', 'currency', 'filed_at', 'created_at', 'summary',
        ]);

        ComplianceCase::query()
            ->where('created_at', '>=', $since)
            ->orderBy('id')
            ->chunkById(200, function ($cases) use ($handle): void {
                foreach ($cases as $case) {
                    fputcsv($handle, [
                        'case',
                        $case->case_number,
                        $case->case_number,
                        $case->type,
                        $case->status,
                        $case->severity,
                        $case->referral_status,
                        $case->recovery_amount_minor,
                        'NGN',
                        $case->filed_at?->toIso8601String(),
                        $case->created_at?->toIso8601String(),
                        mb_substr((string) $case->summary, 0, 500),
                    ]);
                }
            });

        SarFiling::query()
            ->where('created_at', '>=', $since)
            ->orderBy('id')
            ->chunkById(200, function ($filings) use ($handle): void {
                foreach ($filings as $filing) {
                    fputcsv($handle, [
                        'filing',
                        $filing->reference,
                        $filing->case?->case_number,
                        $filing->filing_type,
                        $filing->status,
                        '',
                        '',
                        $filing->amount_minor,
                        $filing->currency?->value,
                        $filing->submitted_at?->toIso8601String(),
                        $filing->created_at?->toIso8601String(),
                        mb_substr((string) $filing->narrative, 0, 500),
                    ]);
                }
            });

        fclose($handle);

        $this->info('AML export written to '.$path);

        return self::SUCCESS;
    }
}
