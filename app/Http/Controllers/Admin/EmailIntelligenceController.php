<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailDomainAssessment;
use App\Models\EmailDomainProfile;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailIntelligenceController extends Controller
{
    public function index(Request $request): View
    {
        $minScore = max(0, (int) $request->query('min_score', 50));
        $since = now()->subDay();

        return view('admin.risk.email-intelligence', [
            'assessments' => EmailDomainAssessment::query()
                ->with(['order.beneficiary'])
                ->where('risk_score', '>=', $minScore)
                ->latest('id')
                ->paginate(40)
                ->withQueryString(),
            'minScore' => $minScore,
            'stats' => [
                'assessments_24h' => EmailDomainAssessment::query()->where('assessed_at', '>=', $since)->count(),
                'high_risk_24h' => EmailDomainAssessment::query()->where('risk_score', '>=', 70)->where('assessed_at', '>=', $since)->count(),
                'disposable_domains' => EmailDomainProfile::query()->where('is_disposable', true)->count(),
                'shared_domains' => EmailDomainProfile::query()
                    ->where('beneficiary_count', '>=', (int) config('email_intelligence.thresholds.shared_domain_profiles', 5))
                    ->count(),
            ],
            'topDomains' => EmailDomainProfile::query()
                ->orderByDesc('beneficiary_count')
                ->orderByDesc('order_count')
                ->limit(15)
                ->get(),
        ]);
    }
}
