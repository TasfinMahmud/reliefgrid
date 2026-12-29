<?php

namespace App\Http\Requests\Vouchers;

use App\Models\VoucherProgramme;
use Illuminate\Foundation\Http\FormRequest;

/** Input of VoucherProgrammeController::store(). */
class StoreVoucherProgrammeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', VoucherProgramme::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'assistance_cycle_id' => ['required', 'integer', 'exists:assistance_cycles,id'],
            'base_value' => ['required', 'numeric', 'min:0', 'max:100000'],
            'per_member_value' => ['required', 'numeric', 'min:0', 'max:100000'],
            'max_value' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'valid_from' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after_or_equal:valid_from', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
