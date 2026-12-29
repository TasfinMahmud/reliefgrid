<?php

namespace App\Http\Requests\Partners;

use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of PartnerController::store() and update(). */
class PartnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $existing = $this->route('partner');

        return $existing ? $this->user()->can('update', $existing) : $this->user()->can('create', Partner::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'type' => ['required', Rule::in(array_keys(Partner::TYPES))],
            'focal_name' => ['nullable', 'string', 'max:120'],
            'focal_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]{6,30}$/'],
            'focal_email' => ['nullable', 'email', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
