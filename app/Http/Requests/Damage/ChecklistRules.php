<?php

namespace App\Http\Requests\Damage;

use App\Models\DamageAssessment;
use Illuminate\Validation\Rule;

/** The damage checklist: the same answers are asked when an assessment is recorded and when it is re-graded. */
trait ChecklistRules
{
    /** @return array<string, array<int, mixed>> */
    protected function checklistRules(): array
    {
        return [
            'cause' => ['required', Rule::in(array_keys(DamageAssessment::CAUSES))],
            'damaged_on' => ['nullable', 'date', 'before_or_equal:today'],
            'shelter_number' => ['nullable', 'string', 'max:30'],
            'roof_damage_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'wall_damage_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'floor' => ['required', Rule::in(array_keys(DamageAssessment::FLOOR))],
            'structure' => ['required', Rule::in(array_keys(DamageAssessment::STRUCTURE))],
            'water' => ['required', Rule::in(array_keys(DamageAssessment::WATER))],
            'exposure' => ['required', Rule::in(array_keys(DamageAssessment::EXPOSURE))],
            'occupied' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
