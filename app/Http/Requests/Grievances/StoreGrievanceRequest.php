<?php

namespace App\Http\Requests\Grievances;

use App\Enums\GrievanceCategory;
use App\Enums\GrievanceUrgency;
use App\Models\Grievance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of GrievanceController::store(). */
class StoreGrievanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Grievance::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'channel' => ['required', Rule::in(array_keys(Grievance::CHANNELS))],
            'language' => ['required', Rule::in(array_keys(Grievance::LANGUAGES))],
            'category' => ['required', Rule::enum(GrievanceCategory::class)],
            'urgency' => ['required', Rule::enum(GrievanceUrgency::class)],
            'subject' => ['required', 'string', 'min:5', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'household_code' => ['nullable', 'string', 'max:20'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'anonymous' => ['nullable', 'boolean'],
            'complainant_name' => ['nullable', 'string', 'max:120'],
            'complainant_contact' => ['nullable', 'string', 'max:60'],
            'received_at' => ['nullable', 'date', 'before_or_equal:now'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
