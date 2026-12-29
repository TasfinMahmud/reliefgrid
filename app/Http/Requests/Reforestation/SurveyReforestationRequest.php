<?php

namespace App\Http\Requests\Reforestation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of ReforestationController::survey(). */
class SurveyReforestationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('record', $this->route('plot'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'surveyed_on' => ['required', 'date', 'before_or_equal:today'],
            'sampled' => ['required', 'integer', 'min:1', 'max:1000000'],
            'alive' => ['required', 'integer', 'min:0', 'lte:sampled'],
            'avg_height_cm' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'issues' => ['nullable', 'array'],
            'issues.*' => [Rule::in(array_keys(config('reforestation.issues')))],
            'action_needed' => ['nullable', Rule::in(array_keys(config('reforestation.actions')))],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
