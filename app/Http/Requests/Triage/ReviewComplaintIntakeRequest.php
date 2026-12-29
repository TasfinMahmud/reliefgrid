<?php

namespace App\Http\Requests\Triage;

use App\Models\ComplaintIntake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The reviewer's decision on a complaint: input of ComplaintIntakeController::review(). */
class ReviewComplaintIntakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('triage', $this->route('intake'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::in(array_keys(config('triage.categories')))],
            'urgency' => ['required', Rule::in(array_keys(ComplaintIntake::URGENCIES))],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
