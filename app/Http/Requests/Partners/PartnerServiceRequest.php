<?php

namespace App\Http\Requests\Partners;

use App\Enums\ServiceCategory;
use App\Enums\ServiceStatus;
use App\Models\PartnerService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of PartnerServiceController::store() and update(). */
class PartnerServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $existing = $this->route('service');

        return $existing ? $this->user()->can('update', $existing) : $this->user()->can('create', PartnerService::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'category' => ['required', Rule::enum(ServiceCategory::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:200'],
            'opening_hours' => ['nullable', 'string', 'max:120'],
            'daily_capacity' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'referral_required' => ['nullable', 'boolean'],
            'status' => ['required', Rule::enum(ServiceStatus::class)],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'block_ids' => ['required', 'array', 'min:1'],
            'block_ids.*' => ['integer', 'exists:blocks,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['block_ids.required' => 'Choose at least one block the service covers.'];
    }
}
