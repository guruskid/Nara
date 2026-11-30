<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\SettingChangeLog;
use App\Models\SettingChangeRequest;
use App\Services\Admin\AuditService;
use App\Services\Admin\SettingChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingChangeController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        return view('admin.settings.changes', [
            'requests' => SettingChangeRequest::query()->with(['requester', 'reviewer'])->latest()->paginate(20),
            'history' => SettingChangeLog::query()->latest('id')->limit(50)->get(),
        ]);
    }

    public function approve(Request $request, SettingChangeRequest $change, SettingChangeService $service): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $service->approve($change, $admin);
        $this->audit->log('settings.change_approved', 'Approved sensitive settings change #'.$change->id.'.', $change);

        return back()->with('success', 'Sensitive settings change approved and applied.');
    }

    public function reject(Request $request, SettingChangeRequest $change, SettingChangeService $service): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $service->reject($change, $admin, $validated['notes']);
        $this->audit->log('settings.change_rejected', 'Rejected sensitive settings change #'.$change->id.'.', $change, ['notes' => $validated['notes']]);

        return back()->with('success', 'Sensitive settings change rejected.');
    }
}
