<?php

namespace App\Http\Requests\Preparedness;

use Illuminate\Foundation\Http\FormRequest;

/** Input of IncidentController::note(). */
class NoteIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('addNote', $this->route('incident'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['required', 'string', 'max:2000']];
    }
}
