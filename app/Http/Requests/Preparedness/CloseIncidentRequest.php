<?php

namespace App\Http\Requests\Preparedness;

use Illuminate\Foundation\Http\FormRequest;

/** Input of IncidentController::close(). */
class CloseIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('close', $this->route('incident'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['verification_notes' => ['required', 'string', 'min:10', 'max:2000']];
    }
}
