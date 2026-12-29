<?php

namespace App\Http\Requests\Household;

use Illuminate\Foundation\Http\FormRequest;

/** Input of HouseholdController::deactivate(). */
class DeactivateHouseholdRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('deactivate', $this->route('household'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }
}
