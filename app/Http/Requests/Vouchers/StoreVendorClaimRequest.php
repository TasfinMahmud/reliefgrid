<?php

namespace App\Http\Requests\Vouchers;

use App\Models\VendorClaim;
use Illuminate\Foundation\Http\FormRequest;

/** Input of VendorClaimController::store(). */
class StoreVendorClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', VendorClaim::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'period_from' => ['nullable', 'date', 'before_or_equal:period_to'],
            'period_to' => ['required', 'date', 'before_or_equal:today'],
            'claimed_amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'invoice_reference' => ['nullable', 'string', 'max:60'],
        ];
    }
}
