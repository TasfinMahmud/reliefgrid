<?php

namespace App\Http\Requests\Triage;

use App\Models\ComplaintIntake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of ComplaintIntakeController::store(). */
class StoreComplaintIntakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ComplaintIntake::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in(['single', 'batch'])],
            'channel' => ['required', Rule::in(array_keys(ComplaintIntake::CHANNELS))],
            'sender' => ['nullable', 'string', 'max:60'],
            'raw_text' => ['required_if:mode,single', 'nullable', 'string', 'min:5', 'max:5000'],
            'received_at' => ['nullable', 'date', 'before_or_equal:now'],
            'batch' => ['required_if:mode,batch', 'nullable', 'string', 'max:50000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['raw_text.required_if' => 'Type what the complainant said.', 'batch.required_if' => 'Paste at least one complaint, one per line.'];
    }
}
