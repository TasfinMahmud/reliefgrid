<?php

namespace App\Http\Requests\Access;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of DataAccessController::decide(). */
class DecideDataAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('review', $this->route('flag'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['justified', 'escalated', 'dismissed'])],
            'note' => ['nullable', 'string', 'max:500', 'required_if:status,justified,escalated'],
        ];
    }
}
