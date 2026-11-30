<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BehaviouralAssessment;
use App\Models\DeviceProfile;
use App\Models\PaymentOrder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeviceIntelligenceController extends Controller
{
    public function index(Request $request): View
    {
        $minScore = max(0, (int) $request->query('min_score', 50));
        $since = now()->subDay();

        return view('admin.risk.device-intelligence', [
            'assessments' => BehaviouralAssessment::query()
                ->with(['order.beneficiary'])
                ->where('risk_score', '>=', $minScore)
                ->latest('id')
                ->paginate(40)
                ->withQueryString(),
            'minScore' => $minScore,
            'stats' => [
                'devices' => DeviceProfile::query()->count(),
                'new_devices_24h' => DeviceProfile::query()->where('first_seen_at', '>=', $since)->count(),
                'high_risk_24h' => BehaviouralAssessment::query()->where('risk_score', '>=', 70)->where('assessed_at', '>=', $since)->count(),
                'assessments_24h' => BehaviouralAssessment::query()->where('assessed_at', '>=', $since)->count(),
            ],
            'topDevices' => PaymentOrder::query()
                ->select('device_hash')
                ->selectRaw('COUNT(DISTINCT beneficiary_id) as accounts')
                ->selectRaw('COUNT(*) as orders')
                ->whereNotNull('device_hash')
                ->where('created_at', '>=', $since)
                ->groupBy('device_hash')
                ->havingRaw('accounts > 1')
                ->orderByDesc('accounts')
                ->limit(10)
                ->get(),
            'topIps' => DeviceProfile::query()
                ->select('ip_hash')
                ->selectRaw('COUNT(*) as devices')
                ->selectRaw('SUM(order_count) as orders')
                ->whereNotNull('ip_hash')
                ->groupBy('ip_hash')
                ->havingRaw('devices > 1')
                ->orderByDesc('devices')
                ->limit(10)
                ->get(),
        ]);
    }
}
