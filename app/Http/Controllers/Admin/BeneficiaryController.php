<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Beneficiary;
use App\Services\Admin\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BeneficiaryController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $query = Beneficiary::query()->withCount('orders');

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('account_name', 'like', '%'.$search.'%')
                    ->orWhere('bank_name', 'like', '%'.$search.'%')
                    ->orWhere('account_number_last4', $search);
            });
        }

        if ($status = $request->query('status')) {
            $query->where('verification_status', $status);
        }

        return view('admin.beneficiaries.index', [
            'beneficiaries' => $query->latest()->paginate(20)->withQueryString(),
        ]);
    }

    public function reveal(Request $request, Beneficiary $beneficiary): JsonResponse
    {
        abort_unless($request->user('admin')?->canViewSensitiveData(), 403);

        $this->audit->log('beneficiary.revealed', 'Revealed beneficiary bank account details.', $beneficiary);

        return response()->json([
            'account_number' => $beneficiary->accountNumber(),
            'account_name' => $beneficiary->account_name,
            'bank_name' => $beneficiary->bank_name,
            'bank_code' => $beneficiary->bank_code,
        ])->header('Cache-Control', 'no-store');
    }
}
