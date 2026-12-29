<?php

namespace App\Http\Requests\Reforestation;

use Illuminate\Foundation\Http\FormRequest;

/** Input of ReforestationController::planting(). */
class PlantingReforestationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('record', $this->route('plot'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'planted_on' => ['required', 'date', 'before_or_equal:today'],
            'species' => ['required', 'string', 'max:120'],
            'seedlings' => ['required', 'integer', 'min:1', 'max:1000000'],
            'source' => ['nullable', 'string', 'max:120'],
            'participants' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
