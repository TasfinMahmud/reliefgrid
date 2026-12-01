<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use App\Models\Voucher;
use App\Services\VoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 16 – voucher verification and redemption at vendors.
 */
class VoucherController extends Controller
{
    public function __construct(private readonly VoucherService $service) {}

    /** Step 1 (scan) and step 2 (amount) of a redemption on one screen. */
    public function redeemForm(Request $request): View
    {
        $this->authorize('redeem', Voucher::class);
        $check = $request->filled('code') ? $this->service->verify($request->string('code')) : null;

        return view('vouchers.redeem', [
            'vendors' => Vendor::active()->orderBy('code')->get(),
            'vendorId' => $request->integer('vendor_id') ?: null,
            'code' => strtoupper(trim((string) $request->input('code', ''))),
            'check' => $check,
        ]);
    }

    public function redeem(Request $request): RedirectResponse
    {
        $this->authorize('redeem', Voucher::class);
        $data = $request->validate([
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'code' => ['required', 'string', 'max:40'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'token_uid' => ['nullable', 'string', 'max:60'],
        ]);
        $vendor = Vendor::findOrFail($data['vendor_id']);
        $redemption = $this->service->redeem($data['code'], $vendor, (float) $data['amount'], $request->user(), $data['token_uid'] ?? null);
        $voucher = $redemption->voucher->fresh('programme');

        return redirect()->route('cash.redeem', ['vendor_id' => $vendor->id])->with('success', sprintf(
            '%s redeemed at %s. Remaining on the voucher: %s.',
            $voucher->programme->money($redemption->amount), $vendor->name, $voucher->programme->money($voucher->balance())));
    }

    public function show(Voucher $voucher): View
    {
        $this->authorize('view', $voucher);
        $voucher->load(['programme', 'household.block', 'redemptions.vendor', 'redemptions.recordedBy', 'redemptions.claim']);

        return view('vouchers.show', ['voucher' => $voucher]);
    }

    public function card(Voucher $voucher): View
    {
        $this->authorize('view', $voucher);
        $voucher->load(['programme', 'household.block']);

        return view('vouchers.programmes.print', ['programme' => $voucher->programme, 'vouchers' => collect([$voucher])]);
    }

    public function cancel(Request $request, Voucher $voucher): RedirectResponse
    {
        $this->authorize('cancel', $voucher);
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->service->cancelVoucher($voucher, $data['cancel_reason'], $request->user());

        return redirect()->route('cash.vouchers.show', $voucher)->with('success', 'Voucher cancelled.');
    }
}
