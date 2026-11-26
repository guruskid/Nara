<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WebhookStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebhookController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $query = WebhookEvent::query();

        if ($provider = $request->query('provider')) {
            $query->where('provider', $provider);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($eventType = $request->query('event_type')) {
            $query->where('event_type', 'like', '%'.$eventType.'%');
        }

        return view('admin.webhooks.index', [
            'events' => $query->latest()->paginate(25)->withQueryString(),
            'statuses' => WebhookStatus::cases(),
        ]);
    }

    public function show(WebhookEvent $webhook): View
    {
        return view('admin.webhooks.show', ['webhook' => $webhook]);
    }

    public function replay(WebhookEvent $webhook): RedirectResponse
    {
        if (! $webhook->signature_valid) {
            return back()->withErrors(['webhook' => 'Events with invalid signatures cannot be replayed.']);
        }

        $webhook->update(['status' => WebhookStatus::Received->value, 'failure_reason' => null]);
        ProcessWebhookEvent::dispatch($webhook->id)->onQueue('webhooks');

        $this->audit->log('webhook.replayed', 'Replayed webhook event '.$webhook->id.'.', $webhook);

        return back()->with('success', 'Webhook queued for reprocessing. Idempotency guards remain active.');
    }
}
