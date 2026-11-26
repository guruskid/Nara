<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Api\ApiKeyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApiClientController extends Controller
{
    public function __construct(
        private readonly ApiKeyService $keys,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
        $query = ApiClient::query()->with('user');

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%')
                    ->orWhere('key_prefix', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($user) use ($search): void {
                        $user->where('email', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%');
                    });
            });
        }

        return view('admin.api-clients.index', [
            'clients' => $query->latest()->paginate(25)->withQueryString(),
            'developers' => User::query()
                ->where('role', UserRole::Developer->value)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'environment' => ['required', 'in:sandbox,live'],
            'rate_limit_per_minute' => ['required', 'integer', 'min:1', 'max:10000'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $issued = $this->keys->issue(
            $validated['name'],
            $validated['environment'],
            (int) $validated['rate_limit_per_minute'],
            $validated['user_id'] ?? null,
        );

        $this->audit->log('api_client.created', 'Created API client '.$issued['client']->name.'.', $issued['client'], [
            'environment' => $issued['client']->environment,
            'rate_limit' => $issued['client']->rate_limit_per_minute,
        ]);

        return redirect()
            ->route('admin.api-clients.index')
            ->with('api_key_created', $issued['key'])
            ->with('success', 'API client created. Copy the key now; it is shown only once.');
    }

    public function revoke(Request $request, ApiClient $client): RedirectResponse
    {
        $client->update(['active' => false]);

        $this->audit->log('api_client.revoked', 'Revoked API client '.$client->name.'.', $client);

        return back()->with('success', 'API client revoked. Existing keys can no longer authenticate.');
    }
}
