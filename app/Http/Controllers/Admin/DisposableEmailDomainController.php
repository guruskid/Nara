<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\DisposableEmailDomain;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DisposableEmailDomainController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        return view('admin.risk.disposable-emails', [
            'domains' => DisposableEmailDomain::query()
                ->orderByDesc('active')
                ->orderBy('domain')
                ->paginate(60),
            'stats' => [
                'active' => DisposableEmailDomain::query()->where('active', true)->count(),
                'total' => DisposableEmailDomain::query()->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $raw = mb_strtolower(trim((string) $request->input('domain')));
        $raw = str_contains($raw, '@') ? substr($raw, strrpos($raw, '@') + 1) : $raw;
        $request->merge(['domain' => ltrim($raw, '.')]);

        $validated = $request->validate([
            'domain' => [
                'required',
                'string',
                'max:190',
                'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/',
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var AdminUser|null $admin */
        $admin = $request->user('admin');
        abort_unless($admin !== null, 403);

        $record = DisposableEmailDomain::query()->updateOrCreate(
            ['domain' => $validated['domain']],
            [
                'active' => true,
                'source' => 'admin',
                'notes' => $validated['notes'] ?? null,
                'created_by_admin_id' => $admin->id,
            ],
        );

        $this->audit->log('risk.disposable_email_added', 'Added disposable email domain '.$record->domain.'.', $record);

        return back()->with('success', 'Disposable email domain blocked.');
    }

    public function toggle(DisposableEmailDomain $domain): RedirectResponse
    {
        $domain->update(['active' => ! $domain->active]);

        $this->audit->log(
            'risk.disposable_email_toggled',
            ($domain->active ? 'Activated' : 'Deactivated').' disposable email domain '.$domain->domain.'.',
            $domain,
        );

        return back()->with('success', $domain->active ? 'Domain blocked again.' : 'Domain unblocked.');
    }
}
