<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.activity.index', [
            'logs' => $this->query($request)->latest('id')->paginate(40)->withQueryString(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $logs = $this->query($request)->latest('id')->limit(10000)->get();

        return response()->streamDownload(function () use ($logs): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['Created at', 'Admin', 'Action', 'Description', 'Subject', 'IP address']);

            foreach ($logs as $log) {
                fputcsv($handle, [
                    $log->created_at?->toIso8601String() ?? '',
                    $log->admin?->email ?? 'system',
                    $log->action,
                    $log->description,
                    $log->subject_type ? $log->subject_type.'#'.$log->subject_id : '',
                    $log->ip_address ?? '',
                ]);
            }

            fclose($handle);
        }, 'nara-audit-log-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function query(Request $request): Builder
    {
        $query = AdminActivityLog::query()->with('admin');

        if ($admin = $request->query('admin')) {
            $query->whereHas('admin', fn (Builder $builder) => $builder->where('email', 'like', '%'.$admin.'%'));
        }

        if ($action = $request->query('action')) {
            $query->where('action', 'like', '%'.$action.'%');
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->where('description', 'like', '%'.$search.'%');
        }

        return $query;
    }
}
