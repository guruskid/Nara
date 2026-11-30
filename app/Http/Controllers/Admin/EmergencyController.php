<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\EmergencyControl;
use App\Services\Admin\EmergencyControlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmergencyController extends Controller
{
    public function index(): View
    {
        $controls = EmergencyControl::query()->with('updatedBy')->get()->keyBy('key');

        return view('admin.emergency.index', [
            'controls' => collect(EmergencyControlService::CONTROLS)->map(
                fn (string $label, string $key): array => [
                    'key' => $key,
                    'label' => $label,
                    'record' => $controls->get($key),
                ],
            ),
        ]);
    }

    public function update(Request $request, EmergencyControlService $controls): RedirectResponse
    {
        $validated = $request->validate([
            'key' => ['required', Rule::in(array_keys(EmergencyControlService::CONTROLS))],
            'enabled' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $controls->set($validated['key'], (bool) $validated['enabled'], $admin, $validated['reason']);

        return back()->with('success', 'Emergency control updated.');
    }
}
