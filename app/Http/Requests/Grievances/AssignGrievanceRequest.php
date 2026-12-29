<?php

namespace App\Http\Requests\Grievances;

use Illuminate\Foundation\Http\FormRequest;

/** Input of GrievanceController::assign(). */
class AssignGrievanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('assign', $this->route('grievance'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
