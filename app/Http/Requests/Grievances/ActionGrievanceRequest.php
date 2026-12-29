<?php

namespace App\Http\Requests\Grievances;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of GrievanceController::action(). */
class ActionGrievanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('act', $this->route('grievance'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'min:5', 'max:2000'],
            'kind' => ['required', Rule::in(['action', 'note'])],
        ];
    }
}
