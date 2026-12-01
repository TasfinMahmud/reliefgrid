<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Enums\ClaimStatus;
use App\Enums\VoucherProgrammeStatus;
use App\Models\VendorClaim;
use App\Models\Voucher;
use App\Models\VoucherProgramme;
use App\Services\VoucherService;

/**
 * Feature 16 – voucher value still to be spent and vendor claims awaiting action.
 */
class VoucherWidget extends AbstractWidget
{
    public function __construct(private readonly VoucherService $service) {}

    public function order(): int
    {
        return 28;
    }

    public function cards(): array
    {
        $outstanding = VoucherProgramme::where('status', VoucherProgrammeStatus::Issued->value)->get()
            ->sum(fn (VoucherProgramme $p) => $this->service->programmeTotals($p)['outstanding']);

        return [
            ['Voucher balance', 'BDT '.number_format($outstanding), route('cash.programmes.index'), Voucher::where('status', 'active')->count().' active vouchers'],
            ['Vendor claims', VendorClaim::open()->count(), route('cash.claims.index'), VendorClaim::where('status', ClaimStatus::Discrepancy->value)->count().' with discrepancies'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Redeem voucher', route('cash.redeem'), 'btn-outline-secondary', 'redeem', Voucher::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.vouchers';
    }

    public function data(): array
    {
        return ['claims' => VendorClaim::with('vendor')->open()->orderByDesc('submitted_at')->limit(5)->get()];
    }
}
