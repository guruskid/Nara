<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = AdminActivityLog::query()->with('admin');

        if ($admin = $request->query('admin')) {
            $query->whereHas('admin', fn ($builder) => $builder->where('email', 'like', '%'.$admin.'%'));
        }

        if ($action = $request->query('action')) {
            $query->where('action', 'like', '%'.$action.'%');
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->where('description', 'like', '%'.$search.'%');
        }

        return view('admin.activity.index', [
            'logs' => $query->latest('id')->paginate(40)->withQueryString(),
        ]);
    }
}
