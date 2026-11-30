<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BeneficiaryKycRecord;
use App\Models\ComplianceCase;
use App\Models\ComplianceScreening;
use App\Models\PayoutDestinationAssessment;
use App\Models\RiskAlert;
use App\Models\SarFiling;
use App\Models\SettlementHold;
use App\Services\Audit\AuditChainService;
use Illuminate\View\View;

class AssuranceController extends Controller
{
    public function index(AuditChainService $chain): View
    {
        $since = now()->subDays(30);
        $resolvedAlerts = RiskAlert::query()
            ->whereNotNull('resolved_at')
            ->where('resolved_at', '>=', $since)
            ->get();
        $averageHours = (float) $resolvedAlerts->avg(
            fn (RiskAlert $alert): float => $alert->created_at->diffInSeconds($alert->resolved_at),
        ) / 3600;

        return view('admin.risk.assurance', [
            'metrics' => [
                'alerts_open' => RiskAlert::query()->where('status', 'open')->count(),
                'alerts_resolved_30d' => $resolvedAlerts->count(),
                'average_alert_hours' => round($averageHours, 1),
                'holds_active' => SettlementHold::query()->where('hold_status', 'active')->count(),
                'holds_released_30d' => SettlementHold::query()->where('hold_status', 'released')->where('released_at', '>=', $since)->count(),
                'kyc_pending' => BeneficiaryKycRecord::query()->where('verification_status', 'pending')->count(),
                'kyc_verified_30d' => BeneficiaryKycRecord::query()->where('verification_status', 'verified')->where('completed_at', '>=', $since)->count(),
                'cases_open' => ComplianceCase::query()->whereIn('status', ['open', 'investigating'])->count(),
                'cases_filed' => ComplianceCase::query()->where('status', 'filed')->count(),
                'filings_draft' => SarFiling::query()->where('status', 'draft')->count(),
                'filings_submitted' => SarFiling::query()->where('status', 'submitted')->count(),
                'screenings_pending' => ComplianceScreening::query()->whereIn('status', ['unscreened', 'potential_match'])->count(),
                'destination_holds' => PayoutDestinationAssessment::query()->where('review_status', 'pending')->where('risk_score', '>=', 70)->count(),
            ],
            'auditChain' => $chain->verify(),
        ]);
    }
}
