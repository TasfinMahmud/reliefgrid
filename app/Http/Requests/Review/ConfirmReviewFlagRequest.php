<?php

namespace App\Http\Requests\Review;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of ReviewFlagController::confirm(). */
class ConfirmReviewFlagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('review', $this->route('flag'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'keep' => ['required', 'integer', Rule::in([$this->route('flag')->household_id, $this->route('flag')->related_household_id])],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['keep.in' => 'Choose which of the two households to keep.'];
    }
}
