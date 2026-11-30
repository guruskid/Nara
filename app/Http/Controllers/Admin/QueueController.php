<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QueueController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        $queues = DB::table('jobs')
            ->selectRaw('queue, count(*) as pending, min(available_at) as oldest')
            ->groupBy('queue')
            ->orderBy('queue')
            ->get();

        $failed = DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->paginate(25);

        return view('admin.queue.index', [
            'queues' => $queues,
            'failed' => $failed,
            'pendingTotal' => DB::table('jobs')->count(),
            'failedTotal' => DB::table('failed_jobs')->count(),
        ]);
    }

    public function retry(string $id): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => [$id]]);

        $this->audit->log('queue.retried', 'Retried failed job '.$id.'.');

        return back()->with('success', 'Failed job queued for retry.');
    }

    public function retryAll(): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => ['all']]);

        $this->audit->log('queue.retried_all', 'Retried all failed jobs.');

        return back()->with('success', 'All failed jobs queued for retry.');
    }

    public function forget(string $id): RedirectResponse
    {
        Artisan::call('queue:forget', ['id' => $id]);

        $this->audit->log('queue.forgotten', 'Deleted failed job '.$id.'.');

        return back()->with('success', 'Failed job deleted.');
    }
}
