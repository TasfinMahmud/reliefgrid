<?php

namespace App\Http\Requests\Reforestation;

use App\Models\Partner;
use App\Models\ReforestationPlot;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of ReforestationController::store() and update(). */
class PlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plot = $this->route('plot');

        return $plot ? $this->user()->can('update', $plot) : $this->user()->can('create', ReforestationPlot::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'block_id' => ['required', 'integer', 'exists:blocks,id'],
            'name' => ['required', 'string', 'max:120'],
            'purpose' => ['required', Rule::in(array_keys(config('reforestation.purposes')))],
            'area_ha' => ['required', 'numeric', 'min:0.01', 'max:10000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'target_seedlings' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'partner_id' => ['nullable', 'integer', class_exists(Partner::class) ? 'exists:partners,id' : 'min:1'],
            'managed_by' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
