<?php

namespace App\Http\Requests\Fuel;

use App\Models\FuelEnrolment;
use Illuminate\Foundation\Http\FormRequest;

/** Input of FuelEnrolmentController::store(). */
class StoreFuelEnrolmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', FuelEnrolment::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'household_code' => ['required', 'string', 'max:20'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'cylinder_serial' => ['nullable', 'string', 'max:40'],
            'stove_serial' => ['nullable', 'string', 'max:40'],
            'enrolled_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
