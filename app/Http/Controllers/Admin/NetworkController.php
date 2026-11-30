<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Risk\NetworkIntelligenceService;
use Illuminate\View\View;

class NetworkController extends Controller
{
    public function index(NetworkIntelligenceService $network): View
    {
        return view('admin.risk.network', [
            'clusters' => $network->clusters(),
        ]);
    }
}
