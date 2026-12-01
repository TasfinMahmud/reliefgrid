<?php

namespace App\Http\Controllers;

use App\Models\Block;
use App\Models\Vendor;
use App\Services\VoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

    public function store(Request $request): RedirectResponse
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

    public function update(Request $request, Vendor $vendor): RedirectResponse
    {
        $this->authorize('update', $vendor);
        $vendor->update($this->validated($request, $vendor));

        return redirect()->route('cash.vendors.index')->with('success', "Vendor {$vendor->code} updated.");
    }

    private function validated(Request $request, ?Vendor $vendor = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('vendors', 'code')->ignore($vendor?->id)],
            'name' => ['required', 'string', 'max:120'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+ \-]{6,30}$/'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['phone.regex' => 'Enter a valid phone number (digits, spaces, + or -).']);
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
