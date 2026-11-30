<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminRole;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $admins = AdminUser::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', [
            'admins' => $admins,
            'search' => $search,
            'roles' => AdminRole::cases(),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', [
            'admin' => new AdminUser(['role' => AdminRole::ReadOnly, 'is_active' => true]),
            'roles' => AdminRole::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateAdmin($request);

        $admin = AdminUser::query()->create($validated);

        $this->audit->log('admin_user.created', 'Created admin user '.$admin->email.'.', $admin, [
            'role' => $admin->role->value,
        ]);

        return redirect()->route('admin.users.index')->with('success', 'Admin user created.');
    }

    public function edit(AdminUser $admin): View
    {
        return view('admin.users.form', [
            'admin' => $admin,
            'roles' => AdminRole::cases(),
        ]);
    }

    public function update(Request $request, AdminUser $admin): RedirectResponse
    {
        $validated = $this->validateAdmin($request, $admin);

        $this->assertCanChangePrivileges($admin, AdminRole::from($validated['role']), (bool) ($validated['is_active'] ?? false));

        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        $admin->update($validated);

        $this->audit->log('admin_user.updated', 'Updated admin user '.$admin->email.'.', $admin, [
            'role' => $admin->role->value,
            'is_active' => $admin->is_active,
        ]);

        return redirect()->route('admin.users.index')->with('success', 'Admin user updated.');
    }

    public function toggle(Request $request, AdminUser $admin): RedirectResponse
    {
        $this->assertCanChangePrivileges($admin, $admin->role, ! $admin->is_active);

        $admin->update(['is_active' => ! $admin->is_active]);

        $this->audit->log(
            $admin->is_active ? 'admin_user.activated' : 'admin_user.deactivated',
            ($admin->is_active ? 'Activated ' : 'Deactivated ').'admin user '.$admin->email.'.',
            $admin,
        );

        return back()->with('success', $admin->is_active ? 'Admin user activated.' : 'Admin user deactivated.');
    }

    public function resetMfa(AdminUser $admin): RedirectResponse
    {
        $admin->forceFill([
            'mfa_secret_encrypted' => null,
            'mfa_recovery_codes_encrypted' => null,
            'mfa_enabled' => false,
            'mfa_email_enabled' => false,
        ])->save();

        $this->audit->log('admin_user.mfa_reset', 'Reset MFA for admin user '.$admin->email.'.', $admin);

        return back()->with('success', 'MFA reset. The admin must set it up again at next sign-in.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAdmin(Request $request, ?AdminUser $admin = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required', 'email:rfc', 'max:191',
                Rule::unique('admin_users', 'email')->ignore($admin?->id),
            ],
            'role' => ['required', 'string', Rule::in(array_column(AdminRole::cases(), 'value'))],
            'password' => [$admin === null ? 'required' : 'nullable', 'string', 'min:12', 'confirmed'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);

        return $validated;
    }

    private function assertCanChangePrivileges(AdminUser $admin, AdminRole $newRole, bool $newActive): void
    {
        /** @var AdminUser $current */
        $current = auth('admin')->user();

        if ($admin->id === $current->id && (! $newActive || $newRole !== AdminRole::SuperAdmin)) {
            throw ValidationException::withMessages([
                'role' => 'You cannot deactivate or demote your own account.',
            ]);
        }

        $losingSuperAdmin = $admin->role === AdminRole::SuperAdmin
            && (! $newActive || $newRole !== AdminRole::SuperAdmin);

        if ($losingSuperAdmin && AdminUser::query()->where('role', AdminRole::SuperAdmin->value)->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages([
                'role' => 'At least one active super administrator is required.',
            ]);
        }
    }
}
