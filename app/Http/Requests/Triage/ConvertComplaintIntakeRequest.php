<?php

namespace App\Http\Requests\Triage;

/** The decision plus the details of the new case: input of ComplaintIntakeController::convert(). */
class ConvertComplaintIntakeRequest extends ReviewComplaintIntakeRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'subject' => ['nullable', 'string', 'min:5', 'max:150'],
            'household_code' => ['nullable', 'string', 'max:20'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'complainant_name' => ['nullable', 'string', 'max:120'],
        ];
    }
}
