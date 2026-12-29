<?php

namespace App\Http\Requests\Preparedness;

use App\Enums\AlertSeverity;
use App\Enums\HazardType;
use App\Models\HazardAlert;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of HazardAlertController::store(). */
class StoreHazardAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', HazardAlert::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'hazard_type' => ['required', Rule::enum(HazardType::class)],
            'severity' => ['required', Rule::enum(AlertSeverity::class)],
            'title' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'block_ids' => ['required', 'array', 'min:1'],
            'block_ids.*' => ['integer', 'exists:blocks,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['block_ids.required' => 'Select at least one block for this alert.'];
    }
}
