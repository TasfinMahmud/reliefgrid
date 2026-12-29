<?php

namespace App\Http\Requests\Vouchers;

use App\Models\Vendor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of VendorController::store() and update(). */
class VendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $existing = $this->route('vendor');

        return $existing ? $this->user()->can('update', $existing) : $this->user()->can('create', Vendor::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('vendors', 'code')->ignore($this->route('vendor')?->id)],
            'name' => ['required', 'string', 'max:120'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+ \-]{6,30}$/'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['phone.regex' => 'Enter a valid phone number (digits, spaces, + or -).'];
    }
}
