<?php

namespace App\Services\Risk;

use App\Models\ComplianceScreening;
use App\Models\RiskAlert;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class ScreeningService
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function screen(string $subjectType, int $subjectId, ?string $subjectName, array $context = []): ComplianceScreening
    {
        $endpoint = (string) config('fraud.screening.endpoint', '');
        $status = 'unscreened';
        $matches = [];
        $provider = 'manual';
        $results = ['message' => 'No screening provider is configured. Review manually before approval.'];

        if ($endpoint !== '') {
            $provider = 'http';

            try {
                $response = Http::withToken((string) config('fraud.screening.api_key', ''))
                    ->timeout(15)
                    ->post($endpoint, [
                        'name' => $subjectName,
                        'type' => $subjectType,
                        'context' => $context,
                    ]);

                if ($response->successful()) {
                    $data = (array) $response->json();
                    $candidate = (string) ($data['status'] ?? 'unscreened');
                    $status = in_array($candidate, ['clear', 'potential_match', 'blocked'], true) ? $candidate : 'unscreened';
                    $matches = (array) ($data['matches'] ?? []);
                    $results = $data;
                } else {
                    $status = 'error';
                    $results = ['message' => 'Screening provider returned HTTP '.$response->status().'.'];
                }
            } catch (\Throwable $exception) {
                $status = 'error';
                $results = ['message' => $exception->getMessage()];
                Log::warning('Compliance screening provider failed', ['message' => $exception->getMessage()]);
            }
        }

        $screening = ComplianceScreening::query()->create([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_name' => $subjectName,
            'provider' => $provider,
            'status' => $status,
            'match_count' => count($matches),
            'results' => $results,
            'screened_at' => now(),
            'next_screen_at' => now()->addDays(30),
        ]);

        if (in_array($status, ['potential_match', 'blocked'], true) && $subjectType === 'payment_order') {
            RiskAlert::query()->create([
                'payment_order_id' => $subjectId,
                'type' => 'sanctions_screening',
                'severity' => $status === 'blocked' ? 'critical' : 'high',
                'status' => 'open',
                'score' => 95,
                'reasons' => ['Screening returned '.$status.'.'],
                'metadata' => ['screening_id' => $screening->id, 'matches' => $matches],
            ]);
        }

        return $screening;
    }
}
