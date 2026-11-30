<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\ComplianceAuditLog;
use App\Models\EvidenceAccessLink;
use App\Services\Compliance\EvidencePackService;
use App\Support\SecureToken;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvidenceAccessController extends Controller
{
    public function download(Request $request, string $token, EvidencePackService $evidence): StreamedResponse
    {
        if ($token === '' || strlen($token) > 200) {
            abort(404);
        }

        $link = EvidenceAccessLink::query()
            ->with('legalRequest')
            ->where('token_hash', SecureToken::hash($token))
            ->first();

        if ($link === null || ! $link->isUsable() || $link->legalRequest === null) {
            abort(404);
        }

        $pack = $evidence->build($link->legalRequest);
        $json = json_encode($pack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $export = $evidence->recordExport($link->legalRequest, (string) $json, null);

        $link->update([
            'last_accessed_at' => now(),
            'access_count' => $link->access_count + 1,
        ]);

        ComplianceAuditLog::query()->create([
            'payment_order_id' => $link->legalRequest->payment_order_id,
            'beneficiary_id' => $link->legalRequest->beneficiary_id,
            'action' => 'legal.evidence_link_accessed',
            'new_state' => [
                'access_link_id' => $link->id,
                'export_id' => $export->id,
                'access_count' => $link->access_count,
            ],
            'reason' => 'Evidence access link used by '.$link->recipient_name.'.',
            'ip_address' => $request->ip(),
        ]);

        return response()->streamDownload(function () use ($json): void {
            echo $json;
        }, 'nara-evidence-'.$link->legalRequest->reference.'.json', [
            'Content-Type' => 'application/json',
            'X-Evidence-SHA256' => $export->file_hash,
            'Cache-Control' => 'no-store',
        ]);
    }
}
