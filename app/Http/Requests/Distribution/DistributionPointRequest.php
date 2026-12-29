<?php

namespace App\Http\Requests\Distribution;

use App\Models\DistributionPoint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of DistributionPointController::store() and update(). */
class DistributionPointRequest extends FormRequest
{
    public function authorize(): bool
    {
        $existing = $this->route('point');

        return $existing ? $this->user()->can('update', $existing) : $this->user()->can('create', DistributionPoint::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('distribution_points', 'code')->ignore($this->route('point')?->id)],
            'name' => ['required', 'string', 'max:120'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
