<?php

namespace App\Http\Requests\Vouchers;

use App\Models\Voucher;
use Illuminate\Foundation\Http\FormRequest;

/** Input of VoucherController::redeem(). */
class RedeemVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('redeem', Voucher::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'code' => ['required', 'string', 'max:40'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'token_uid' => ['nullable', 'string', 'max:60'],
        ];
    }
}
