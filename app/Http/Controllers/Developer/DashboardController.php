<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\ApiRequestLog;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\Api\ApiKeyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $clients = $user->accessibleApiClients()->latest()->get();
        $apiLogs = ApiRequestLog::query()
            ->whereIn('api_client_id', $clients->pluck('id'))
            ->latest('id')
            ->limit(15)
            ->get();

        $orders = PaymentOrder::query()
            ->with(['collections', 'settlement'])
            ->whereIn('api_client_id', $clients->pluck('id'))
            ->latest()
            ->limit(15)
            ->get();

        return view('developer.dashboard', [
            'user' => $user->load('liveRequest'),
            'organisation' => $user->currentOrganisation(),
            'clients' => $clients,
            'orders' => $orders,
            'apiLogs' => $apiLogs,
            'stats' => [
                'keys' => $clients->count(),
                'active_keys' => $clients->where('active', true)->count(),
                'orders' => PaymentOrder::query()->whereIn('api_client_id', $clients->pluck('id'))->count(),
                'settled' => PaymentOrder::query()->whereIn('api_client_id', $clients->pluck('id'))->where('status', 'settled')->count(),
            ],
        ]);
    }

    public function storeKey(Request $request, ApiKeyService $keys): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'environment' => ['nullable', 'in:sandbox,live'],
        ]);

        $environment = $validated['environment'] ?? 'sandbox';

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'name' => 'Verify your email address before creating API keys.',
            ]);
        }

        if ($environment === 'live' && ! $user->hasLiveAccess()) {
            throw ValidationException::withMessages([
                'environment' => 'Your live access must be approved before creating a live key.',
            ]);
        }

        if ($environment === 'live' && $user->apiClients()->where('environment', 'live')->where('active', true)->exists()) {
            throw ValidationException::withMessages([
                'environment' => 'You already have an active live key. Revoke it before creating another.',
            ]);
        }

        $issued = $keys->issue(
            name: $validated['name'],
            environment: $environment,
            rateLimitPerMinute: $environment === 'live' ? 120 : 60,
            userId: $user->id,
        );

        return redirect()->route('developer.dashboard')
            ->with('api_key_created', $issued['key'])
            ->with('success', ($environment === 'live' ? 'Live' : 'Sandbox').' API key created. Copy it now; it will not be shown again.');
    }

    public function revokeKey(Request $request, ApiClient $client): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($client->user_id === $user->id, 403);

        $client->update(['active' => false]);

        return back()->with('success', 'API key revoked.');
    }
}
