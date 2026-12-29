<?php

namespace App\Http\Requests\Vouchers;

use Illuminate\Foundation\Http\FormRequest;

/** Input of VendorClaimController::settle(). */
class SettleVendorClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('settle', $this->route('claim'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['payment_reference' => ['required', 'string', 'max:60']];
    }
}
