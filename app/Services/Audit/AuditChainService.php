<?php

namespace App\Services\Audit;

use App\Models\AuditChainEntry;
use Illuminate\Support\Facades\DB;

final class AuditChainService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function append(string $source, ?int $sourceId, array $payload): AuditChainEntry
    {
        return DB::transaction(function () use ($source, $sourceId, $payload): AuditChainEntry {
            $last = AuditChainEntry::query()->orderByDesc('sequence')->lockForUpdate()->first();
            $sequence = ($last?->sequence ?? 0) + 1;
            $previous = $last?->chain_hash;
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $chainHash = hash('sha256', $sequence.'|'.($previous ?? '').'|'.$payloadHash);

            return AuditChainEntry::query()->create([
                'sequence' => $sequence,
                'source' => $source,
                'source_id' => $sourceId,
                'payload_hash' => $payloadHash,
                'previous_hash' => $previous,
                'chain_hash' => $chainHash,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * @return array{valid: bool, checked: int, broken_at: ?int}
     */
    public function verify(): array
    {
        $previous = null;
        $checked = 0;

        foreach (AuditChainEntry::query()->orderBy('sequence')->cursor() as $entry) {
            if ((int) $entry->sequence !== $checked + 1) {
                return ['valid' => false, 'checked' => $checked, 'broken_at' => (int) $entry->sequence];
            }

            if (($entry->previous_hash ?? null) !== $previous) {
                return ['valid' => false, 'checked' => $checked, 'broken_at' => (int) $entry->sequence];
            }

            $expected = hash('sha256', $entry->sequence.'|'.($entry->previous_hash ?? '').'|'.$entry->payload_hash);

            if (! hash_equals($expected, $entry->chain_hash)) {
                return ['valid' => false, 'checked' => $checked, 'broken_at' => (int) $entry->sequence];
            }

            $previous = $entry->chain_hash;
            $checked++;
        }

        return ['valid' => true, 'checked' => $checked, 'broken_at' => null];
    }
}
