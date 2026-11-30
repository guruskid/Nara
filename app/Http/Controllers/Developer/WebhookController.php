<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\ApiWebhookDelivery;
use App\Models\ApiWebhookEndpoint;
use App\Models\User;
use App\Rules\WebhookUrl;
use App\Services\Api\ApiWebhookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WebhookController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $clients = $user->accessibleApiClients()->latest()->get();
        $clientIds = $clients->pluck('id');

        $endpoints = ApiWebhookEndpoint::query()
            ->with('apiClient')
            ->whereIn('api_client_id', $clientIds)
            ->latest()
            ->get();

        $deliveries = ApiWebhookDelivery::query()
            ->with(['endpoint', 'order'])
            ->whereIn('api_client_id', $clientIds)
            ->latest('id')
            ->limit(40)
            ->get();

        return view('developer.webhooks', [
            'user' => $user,
            'clients' => $clients,
            'manageableClients' => $clients->filter(fn (ApiClient $client): bool => $user->canManageApiClient($client))->values(),
            'endpoints' => $endpoints,
            'deliveries' => $deliveries,
            'events' => ApiWebhookEndpoint::EVENTS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $client = $this->ownedClient($request, (int) $request->input('api_client_id'));

        abort_unless($user->canManageApiClient($client), 403);

        $validated = $request->validate([
            'api_client_id' => ['required', 'integer'],
            'url' => ['required', 'string', 'max:500', new WebhookUrl],
            'description' => ['nullable', 'string', 'max:160'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in(array_keys(ApiWebhookEndpoint::EVENTS))],
            'active' => ['nullable', 'boolean'],
        ]);

        $endpoint = ApiWebhookEndpoint::query()->create([
            'api_client_id' => $client->id,
            'url' => $validated['url'],
            'description' => $validated['description'] ?? null,
            'events' => array_values(array_unique($validated['events'])),
            'secret_encrypted' => bin2hex(random_bytes(32)),
            'active' => (bool) ($validated['active'] ?? true),
        ]);

        return back()->with('success', 'Webhook endpoint created. Copy the signing secret now.');
    }

    public function update(Request $request, ApiWebhookEndpoint $endpoint): RedirectResponse
    {
        $this->authorizeEndpoint($request, $endpoint);

        $validated = $request->validate([
            'url' => ['required', 'string', 'max:500', new WebhookUrl],
            'description' => ['nullable', 'string', 'max:160'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in(array_keys(ApiWebhookEndpoint::EVENTS))],
            'active' => ['nullable', 'boolean'],
        ]);

        $endpoint->update([
            'url' => $validated['url'],
            'description' => $validated['description'] ?? null,
            'events' => array_values(array_unique($validated['events'])),
            'active' => (bool) ($validated['active'] ?? false),
        ]);

        return back()->with('success', 'Webhook endpoint updated.');
    }

    public function destroy(Request $request, ApiWebhookEndpoint $endpoint): RedirectResponse
    {
        $this->authorizeEndpoint($request, $endpoint);
        $endpoint->delete();

        return back()->with('success', 'Webhook endpoint deleted.');
    }

    public function rotate(Request $request, ApiWebhookEndpoint $endpoint): RedirectResponse
    {
        $this->authorizeEndpoint($request, $endpoint);
        $endpoint->update(['secret_encrypted' => bin2hex(random_bytes(32))]);

        return back()->with('success', 'Signing secret rotated. Update your endpoint before the next delivery.');
    }

    public function test(Request $request, ApiWebhookEndpoint $endpoint, ApiWebhookService $webhooks): RedirectResponse
    {
        $this->authorizeEndpoint($request, $endpoint);

        if (! $endpoint->active) {
            return back()->with('error', 'Activate the endpoint before sending a test delivery.');
        }

        $webhooks->sendTest($endpoint);

        return back()->with('success', 'Test delivery queued. Check the delivery log below.');
    }

    public function replay(Request $request, ApiWebhookDelivery $delivery, ApiWebhookService $webhooks): RedirectResponse
    {
        $this->authorizeDelivery($request, $delivery);
        $webhooks->replay($delivery);

        return back()->with('success', 'Webhook delivery requeued.');
    }

    private function ownedClient(Request $request, int $clientId): ApiClient
    {
        /** @var User $user */
        $user = $request->user();

        return $user->accessibleApiClients()->whereKey($clientId)->firstOrFail();
    }

    private function authorizeEndpoint(Request $request, ApiWebhookEndpoint $endpoint): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($endpoint->apiClient !== null && $user->canManageApiClient($endpoint->apiClient), 403);
    }

    private function authorizeDelivery(Request $request, ApiWebhookDelivery $delivery): void
    {
        /** @var User $user */
        $user = $request->user();

        $client = ApiClient::query()->find($delivery->api_client_id);

        abort_unless($client !== null && $user->canManageApiClient($client), 403);
    }
}
