<?php

namespace App\Http\Requests\Damage;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DamageAssessmentController::update(). */
class UpdateDamageAssessmentRequest extends FormRequest
{
    use ChecklistRules;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('assessment'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->checklistRules();
    }
}
