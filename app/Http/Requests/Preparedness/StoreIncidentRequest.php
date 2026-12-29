<?php

namespace App\Http\Requests\Preparedness;

use App\Enums\HazardType;
use App\Models\Incident;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of IncidentController::store(). */
class StoreIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Incident::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'block_id' => ['required', 'integer', 'exists:blocks,id'],
            'hazard_type' => ['required', Rule::enum(HazardType::class)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
            'hazard_alert_id' => ['nullable', 'integer', 'exists:hazard_alerts,id'],
            'households_affected' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'people_affected' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['occurred_at.before_or_equal' => 'The incident time cannot be in the future.'];
    }
}
