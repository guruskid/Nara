<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Models\FraudWatchlistEntry;
use App\Models\FraudWatchlistIdentity;
use App\Services\Admin\AuditService;
use App\Services\Risk\FraudWatchlistService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FraudWatchlistController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        return view('admin.risk.watchlist', [
            'entries' => FraudWatchlistEntry::query()
                ->with(['beneficiary', 'confirmedBy'])
                ->withCount('identities')
                ->latest('id')
                ->paginate(40),
            'stats' => [
                'active' => FraudWatchlistEntry::query()->where('status', 'active')->count(),
                'cleared' => FraudWatchlistEntry::query()->where('status', 'cleared')->count(),
                'identities' => FraudWatchlistIdentity::query()
                    ->whereHas('entry', fn ($query) => $query->where('status', 'active'))
                    ->count(),
            ],
        ]);
    }

    public function store(Request $request, FraudWatchlistService $watchlist): RedirectResponse
    {
        $validated = $request->validate([
            'beneficiary_id' => ['required', 'integer', 'exists:beneficiaries,id'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        /** @var AdminUser|null $admin */
        $admin = $request->user('admin');
        abort_unless($admin !== null, 403);

        $beneficiary = Beneficiary::query()->findOrFail($validated['beneficiary_id']);

        $existing = FraudWatchlistEntry::query()
            ->where('beneficiary_id', $beneficiary->id)
            ->where('status', 'active')
            ->exists();

        if ($existing) {
            return back()->with('error', 'This beneficiary already has an active confirmed-fraud entry.');
        }

        $entry = $watchlist->confirm($beneficiary, $admin, $validated['reason']);

        $this->audit->log('risk.watchlist_confirmed', 'Confirmed fraud watchlist entry #'.$entry->id.'.', $entry, [
            'beneficiary_id' => $beneficiary->id,
            'reason' => $validated['reason'],
        ]);

        return back()->with('success', 'Beneficiary confirmed as fraud. Linked identities were blocked and outstanding settlements held.');
    }

    public function clear(Request $request, FraudWatchlistEntry $entry, FraudWatchlistService $watchlist): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        /** @var AdminUser|null $admin */
        $admin = $request->user('admin');
        abort_unless($admin !== null, 403);

        if ($entry->status !== 'active') {
            return back()->with('error', 'This watchlist entry is not active.');
        }

        $watchlist->clear($entry, $admin, $validated['reason']);
        $this->audit->log('risk.watchlist_cleared', 'Cleared fraud watchlist entry #'.$entry->id.'.', $entry, [
            'reason' => $validated['reason'],
        ]);

        return back()->with('success', 'Watchlist entry cleared. Linked blocklist entries remain active for separate review.');
    }
}
