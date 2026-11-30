<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Risk\IdentityGraphService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IdentityGraphController extends Controller
{
    public function index(Request $request, IdentityGraphService $graph): View
    {
        $search = trim((string) $request->query('q', ''));

        return view('admin.risk.identity-graph', [
            'search' => $search,
            'results' => $search !== '' ? $graph->search($search) : null,
            'clusters' => $graph->clusters(),
        ]);
    }
}
