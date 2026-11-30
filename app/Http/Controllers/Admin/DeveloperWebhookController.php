<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiWebhookDelivery;
use App\Models\ApiWebhookEndpoint;
use App\Services\Admin\AuditService;
use App\Services\Api\ApiWebhookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeveloperWebhookController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));

        $endpoints = ApiWebhookEndpoint::query()
            ->with('apiClient.user')
            ->latest()
            ->limit(50)
            ->get();

        $deliveries = ApiWebhookDelivery::query()
            ->with(['endpoint.apiClient.user', 'order'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(40)
            ->withQueryString();

        return view('admin.developer-webhooks.index', [
            'endpoints' => $endpoints,
            'deliveries' => $deliveries,
            'status' => $status,
            'failedCount' => ApiWebhookDelivery::query()->where('status', 'failed')->count(),
        ]);
    }

    public function replay(ApiWebhookDelivery $delivery, ApiWebhookService $webhooks): RedirectResponse
    {
        $webhooks->replay($delivery);

        $this->audit->log('developer_webhook.replayed', 'Replayed webhook delivery #'.$delivery->id.'.', $delivery);

        return back()->with('success', 'Webhook delivery requeued.');
    }
}
