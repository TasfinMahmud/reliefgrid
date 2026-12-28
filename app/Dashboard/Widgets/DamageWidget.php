<?php

namespace App\Dashboard\Widgets;

use App\Dashboard\AbstractWidget;
use App\Models\DamageAssessment;

/**
 * Feature 13 – shelters graded major or destroyed.
 */
class DamageWidget extends AbstractWidget
{
    public function order(): int
    {
        return 42;
    }

    public function cards(): array
    {
        $severe = DamageAssessment::final()->whereIn('grade', ['major', 'destroyed'])->count();
        $occupied = DamageAssessment::final()->where('grade', 'destroyed')->where('occupied', true)->count();

        return [
            ['Severely damaged shelters', $severe, route('damage.index', ['status' => 'final']), $occupied.' destroyed and still occupied'],
        ];
    }

    public function actions(): array
    {
        return [
            ['Grade damage', route('damage.create'), 'btn-outline-secondary', 'create', DamageAssessment::class],
        ];
    }

    public function view(): ?string
    {
        return 'dashboard.widgets.damage';
    }

    public function data(): array
    {
        return ['assessments' => DamageAssessment::with(['block', 'household'])->whereIn('grade', ['major', 'destroyed'])
            ->orderByRaw("CASE grade WHEN 'destroyed' THEN 0 ELSE 1 END")->orderByDesc('assessed_at')->limit(5)->get()];
    }
}
