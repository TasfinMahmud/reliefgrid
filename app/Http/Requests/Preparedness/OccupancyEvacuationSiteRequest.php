<?php

namespace App\Http\Requests\Preparedness;

use Illuminate\Foundation\Http\FormRequest;

/** Input of EvacuationSiteController::occupancy(). */
class OccupancyEvacuationSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('updateOccupancy', $this->route('site'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'occupancy' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
