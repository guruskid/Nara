<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Webhooks\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProviderWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentWebhookService $webhooks): JsonResponse
    {
        $result = $webhooks->ingest($provider, $request);

        return response()->json([
            'status' => $result['accepted'] ? 'accepted' : 'rejected',
            'message' => $result['message'],
        ], $result['accepted'] ? 200 : 400);
    }
}
