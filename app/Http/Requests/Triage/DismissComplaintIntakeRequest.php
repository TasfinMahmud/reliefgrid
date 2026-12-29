<?php

namespace App\Http\Requests\Triage;

use Illuminate\Foundation\Http\FormRequest;

/** Input of ComplaintIntakeController::dismiss(). */
class DismissComplaintIntakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('triage', $this->route('intake'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:1000']];
    }
}
