<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BeneficiaryKycRecord;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KycReviewController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'pending');

        return view('admin.kyc.index', [
            'status' => $status,
            'records' => BeneficiaryKycRecord::query()
                ->with('beneficiary')
                ->when($status !== '', fn ($query) => $query->where('verification_status', $status))
                ->latest('submitted_at')
                ->paginate(40)
                ->withQueryString(),
            'stats' => [
                'pending' => BeneficiaryKycRecord::query()->where('verification_status', 'pending')->count(),
                'verified_today' => BeneficiaryKycRecord::query()->where('verification_status', 'verified')->whereDate('completed_at', today())->count(),
                'rejected_today' => BeneficiaryKycRecord::query()->where('verification_status', 'rejected')->whereDate('completed_at', today())->count(),
            ],
        ]);
    }
}
