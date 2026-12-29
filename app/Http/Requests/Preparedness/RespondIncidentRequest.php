<?php

namespace App\Http\Requests\Preparedness;

use Illuminate\Foundation\Http\FormRequest;

/** Input of IncidentController::respond(). */
class RespondIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('respond', $this->route('incident'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'response_notes' => ['required', 'string', 'min:10', 'max:3000'],
            'households_affected' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'people_affected' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'injuries' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'deaths' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'evacuation_site_id' => ['nullable', 'integer', 'exists:evacuation_sites,id'],
        ];
    }
}
