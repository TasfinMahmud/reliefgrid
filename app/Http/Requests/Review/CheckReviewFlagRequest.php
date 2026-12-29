<?php

namespace App\Http\Requests\Review;

use App\Models\ReviewFlag;
use Illuminate\Foundation\Http\FormRequest;

/** Input of ReviewFlagController::check(). */
class CheckReviewFlagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('check', ReviewFlag::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'head_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'shelter_number' => ['nullable', 'string', 'max:30'],
            'head_age' => ['nullable', 'integer', 'min:1', 'max:120'],
            'household_size' => ['nullable', 'integer', 'min:1', 'max:60'],
        ];
    }
}
