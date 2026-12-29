<?php

namespace App\Http\Requests\Forecast;

use App\Models\DemandForecastRun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of DemandForecastController::generate(). */
class GenerateDemandForecastRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('generate', DemandForecastRun::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'horizon_days' => ['required', 'integer', Rule::in(config('forecast.horizons'))],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
