<?php

namespace App\Http\Requests\Grievances;

use Illuminate\Foundation\Http\FormRequest;

/** Input of GrievanceController::close(). */
class CloseGrievanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('close', $this->route('grievance'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['closure_note' => ['nullable', 'string', 'max:1000']];
    }
}
