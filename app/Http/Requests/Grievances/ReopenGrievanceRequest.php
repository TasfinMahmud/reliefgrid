<?php

namespace App\Http\Requests\Grievances;

use Illuminate\Foundation\Http\FormRequest;

/** Input of GrievanceController::reopen(). */
class ReopenGrievanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reopen', $this->route('grievance'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:1000']];
    }
}
