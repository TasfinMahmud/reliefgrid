<?php

namespace App\Http\Controllers;

use App\Enums\ClaimStatus;
use App\Http\Requests\Vouchers\ApproveVendorClaimRequest;
use App\Http\Requests\Vouchers\RejectVendorClaimRequest;
use App\Http\Requests\Vouchers\SettleVendorClaimRequest;
use App\Http\Requests\Vouchers\StoreVendorClaimRequest;
use App\Models\Vendor;
use App\Models\VendorClaim;
use App\Services\VoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 16 – vendor claims: batch, reconcile, review, settle.
 */
class VendorClaimController extends Controller
{
    public function __construct(private readonly VoucherService $service) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', VendorClaim::class);

        $claims = VendorClaim::with(['vendor', 'submittedBy'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderByRaw("CASE status WHEN 'discrepancy' THEN 0 WHEN 'reconciled' THEN 1 WHEN 'approved' THEN 1 ELSE 2 END")
            ->orderByDesc('submitted_at')->paginate(20)->withQueryString();

        return view('vouchers.claims.index', ['claims' => $claims, 'statuses' => ClaimStatus::cases()]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', VendorClaim::class);
        $vendors = Vendor::orderBy('code')->get()->map(function (Vendor $v) {
            $v->setAttribute('unclaimed', $this->service->unclaimedFor($v));

            return $v;
        });

        return view('vouchers.claims.create', ['vendors' => $vendors, 'vendorId' => $request->integer('vendor_id') ?: null]);
    }

    public function store(StoreVendorClaimRequest $request): RedirectResponse
    {
        $this->authorize('create', VendorClaim::class);
        $data = $request->validated();
        $claim = $this->service->submitClaim($data, $request->user());

        return redirect()->route('cash.claims.show', $claim)->with($claim->status === ClaimStatus::Reconciled ? 'success' : 'info',
            $claim->status === ClaimStatus::Reconciled
                ? "Claim {$claim->code} reconciled: the invoice matches the recorded redemptions."
                : "Claim {$claim->code} does not match the recorded redemptions and has been raised for review.");
    }

    public function show(VendorClaim $claim): View
    {
        $this->authorize('view', $claim);
        $claim->load(['vendor', 'submittedBy', 'reviewedBy', 'settledBy', 'redemptions.voucher.household', 'redemptions.recordedBy']);

        return view('vouchers.claims.show', ['claim' => $claim]);
    }

    public function approve(ApproveVendorClaimRequest $request, VendorClaim $claim): RedirectResponse
    {
        $this->authorize('review', $claim);
        $data = $request->validated();
        $this->service->approveClaim($claim, $data['review_note'], $request->user());

        return redirect()->route('cash.claims.show', $claim)->with('success', 'Claim approved for the verified amount.');
    }

    public function reject(RejectVendorClaimRequest $request, VendorClaim $claim): RedirectResponse
    {
        $this->authorize('review', $claim);
        $data = $request->validated();
        $this->service->rejectClaim($claim, $data['review_note'], $request->user());

        return redirect()->route('cash.claims.show', $claim)->with('success', 'Claim rejected. Its redemptions can be included in a corrected claim.');
    }

    public function settle(SettleVendorClaimRequest $request, VendorClaim $claim): RedirectResponse
    {
        $this->authorize('settle', $claim);
        $data = $request->validated();
        $this->service->settle($claim, $data['payment_reference'], $request->user());

        return redirect()->route('cash.claims.show', $claim)->with('success', "Claim {$claim->code} settled.");
    }
}
