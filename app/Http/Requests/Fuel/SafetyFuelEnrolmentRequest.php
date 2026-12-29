<?php

namespace App\Http\Requests\Fuel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of FuelEnrolmentController::safety(). */
class SafetyFuelEnrolmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('handover', $this->route('enrolment'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['result' => ['required', Rule::in(['ok', 'issues'])], 'notes' => ['nullable', 'string', 'max:500', 'required_if:result,issues']];
    }
}
