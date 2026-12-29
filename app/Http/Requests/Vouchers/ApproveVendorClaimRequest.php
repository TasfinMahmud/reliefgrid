<?php

namespace App\Http\Requests\Vouchers;

use Illuminate\Foundation\Http\FormRequest;

/** Input of VendorClaimController::approve(). */
class ApproveVendorClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('review', $this->route('claim'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['review_note' => ['required', 'string', 'min:10', 'max:1000']];
    }
}
