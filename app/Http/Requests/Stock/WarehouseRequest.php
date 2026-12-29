<?php

namespace App\Http\Requests\Stock;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of WarehouseController::store() and update(). */
class WarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $existing = $this->route('warehouse');

        return $existing ? $this->user()->can('update', $existing) : $this->user()->can('create', Warehouse::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', Rule::unique('warehouses', 'code')->ignore($this->route('warehouse')?->id)],
            'name' => ['required', 'string', 'max:120'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
