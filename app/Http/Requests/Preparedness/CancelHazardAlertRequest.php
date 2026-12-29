<?php

namespace App\Http\Requests\Preparedness;

use Illuminate\Foundation\Http\FormRequest;

/** Input of HazardAlertController::cancel(). */
class CancelHazardAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('cancel', $this->route('alert'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['cancel_reason' => ['required', 'string', 'max:255']];
    }
}
