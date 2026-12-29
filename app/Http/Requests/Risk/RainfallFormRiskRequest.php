<?php

namespace App\Http\Requests\Risk;

use App\Models\BlockRiskScore;
use Illuminate\Foundation\Http\FormRequest;

/** Input of RiskController::rainfallForm(). */
class RainfallFormRiskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('record', BlockRiskScore::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['date' => ['nullable', 'date', 'before_or_equal:today']];
    }
}
