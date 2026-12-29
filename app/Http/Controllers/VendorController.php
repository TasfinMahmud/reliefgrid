<?php

namespace App\Http\Controllers;

use App\Http\Requests\Vouchers\VendorRequest;
use App\Models\Block;
use App\Models\Vendor;
use App\Services\VoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Feature 16 – vendors registered to accept vouchers.
 */
class VendorController extends Controller
{
    public function index(VoucherService $service): View
    {
        $this->authorize('viewAny', Vendor::class);

        $vendors = Vendor::with('block')->withCount('redemptions')->withSum('redemptions', 'amount')->orderBy('code')->get()
            ->map(function (Vendor $v) use ($service) {
                $v->setAttribute('unclaimed', $service->unclaimedFor($v));

                return $v;
            });

        return view('vouchers.vendors.index', ['vendors' => $vendors]);
    }

    public function create(): View
    {
        $this->authorize('create', Vendor::class);

        return view('vouchers.vendors.form', ['vendor' => new Vendor(['is_active' => true]), 'blocks' => Block::orderBy('code')->get()]);
    }

    public function store(VendorRequest $request): RedirectResponse
    {
        $this->authorize('create', Vendor::class);
        $vendor = Vendor::create($this->validated($request));

        return redirect()->route('cash.vendors.index')->with('success', "Vendor {$vendor->code} registered.");
    }

    public function edit(Vendor $vendor): View
    {
        $this->authorize('update', $vendor);

        return view('vouchers.vendors.form', ['vendor' => $vendor, 'blocks' => Block::orderBy('code')->get()]);
    }

    public function update(VendorRequest $request, Vendor $vendor): RedirectResponse
    {
        $this->authorize('update', $vendor);
        $vendor->update($this->validated($request, $vendor));

        return redirect()->route('cash.vendors.index')->with('success', "Vendor {$vendor->code} updated.");
    }

    private function validated(VendorRequest $request, ?Vendor $vendor = null): array
    {
        $data = $request->validated();
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
