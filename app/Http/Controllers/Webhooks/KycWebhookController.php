<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\BeneficiaryKycRecord;
use App\Services\Compliance\BeneficiaryVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class KycWebhookController extends Controller
{
    public function __invoke(Request $request, BeneficiaryVerificationService $verification): JsonResponse
    {
        $secret = (string) config('compliance.kyc_provider.webhook_secret', '');

        if ($secret === '') {
            return response()->json(['message' => 'KYC webhook is not configured.'], 503);
        }

        $raw = $request->getContent();
        $signature = (string) $request->header('X-KYC-Signature', '');
        $expected = hash_hmac('sha256', $raw, $secret);

        if ($signature === '' || ! hash_equals($expected, $signature)) {
            Log::warning('Rejected KYC webhook with invalid signature', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        $payload = json_decode($raw, true);
        $payload = is_array($payload) ? $payload : [];
        $reference = (string) ($payload['reference'] ?? '');
        $status = strtolower((string) ($payload['status'] ?? ''));

        $record = BeneficiaryKycRecord::query()->where('provider_reference', $reference)->first();

        if ($record === null) {
            return response()->json(['message' => 'Unknown KYC reference.'], 404);
        }

        if (in_array($status, ['verified', 'approved', 'clear'], true)) {
            $record->update(['verification_status' => 'verified', 'completed_at' => now()]);
            $verification->approve($record->beneficiary, null, 'KYC provider webhook confirmed verification.');
        } elseif (in_array($status, ['rejected', 'declined', 'failed'], true)) {
            $record->update(['verification_status' => 'rejected', 'completed_at' => now()]);
            $verification->reject($record->beneficiary, null, 'KYC provider webhook reported rejection.');
        } else {
            $record->update(['verification_status' => 'pending']);
        }

        return response()->json(['status' => 'accepted']);
    }
}
