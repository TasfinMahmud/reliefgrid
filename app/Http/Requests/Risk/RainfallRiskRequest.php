<?php

namespace App\Http\Requests\Risk;

use App\Models\BlockRiskScore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of RiskController::rainfall(). */
class RainfallRiskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('record', BlockRiskScore::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reading_date' => ['required', 'date', 'before_or_equal:today', 'after:-1 year'],
            'source' => ['required', Rule::in(['gauge', 'manual'])],
            'rainfall' => ['required', 'array'],
            'rainfall.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reading_date.before_or_equal' => 'Rainfall cannot be recorded for a future date.'];
    }
}
