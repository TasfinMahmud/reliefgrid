<?php

namespace App\Http\Requests\Review;

use Illuminate\Foundation\Http\FormRequest;

/** Input of ReviewFlagController::resolve(). */
class ResolveReviewFlagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('review', $this->route('flag'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['required', 'string', 'min:5', 'max:1000']];
    }
}
