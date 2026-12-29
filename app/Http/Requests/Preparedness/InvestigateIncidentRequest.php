<?php

namespace App\Http\Requests\Preparedness;

use Illuminate\Foundation\Http\FormRequest;

/** Input of IncidentController::investigate(). */
class InvestigateIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('investigate', $this->route('incident'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['investigation_notes' => ['required', 'string', 'min:10', 'max:3000']];
    }
}
