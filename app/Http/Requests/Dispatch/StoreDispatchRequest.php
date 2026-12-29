<?php

namespace App\Http\Requests\Dispatch;

use App\Models\Dispatch;
use Illuminate\Foundation\Http\FormRequest;

/** Input of DispatchController::store(). */
class StoreDispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Dispatch::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'destination_block_id' => ['required', 'integer', 'exists:blocks,id'],
            'destination_point' => ['required', 'string', 'max:120'],
            'planned_for' => ['required', 'date', 'after_or_equal:today'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['planned_for.after_or_equal' => 'A dispatch cannot be planned in the past.'];
    }
}
