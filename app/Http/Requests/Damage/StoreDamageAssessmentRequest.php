<?php

namespace App\Http\Requests\Damage;

use App\Models\DamageAssessment;
use Illuminate\Foundation\Http\FormRequest;

/** Input of DamageAssessmentController::store(). */
class StoreDamageAssessmentRequest extends FormRequest
{
    use ChecklistRules;

    public function authorize(): bool
    {
        return $this->user()->can('create', DamageAssessment::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->checklistRules() + [
            'household_code' => ['nullable', 'string', 'max:20'],
            'shelter_repair_request_id' => ['nullable', 'integer', 'exists:shelter_repair_requests,id'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'photos' => ['required', 'array', 'min:1', 'max:'.config('damage.max_photos')],
            'photos.*' => ['image', 'max:'.config('damage.photo_max_kb')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['photos.required' => 'Add at least one photo of the damage.'];
    }
}
