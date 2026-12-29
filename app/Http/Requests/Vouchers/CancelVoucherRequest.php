<?php

namespace App\Http\Requests\Vouchers;

use Illuminate\Foundation\Http\FormRequest;

/** Input of VoucherController::cancel(). */
class CancelVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('cancel', $this->route('voucher'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['cancel_reason' => ['required', 'string', 'min:5', 'max:500']];
    }
}
