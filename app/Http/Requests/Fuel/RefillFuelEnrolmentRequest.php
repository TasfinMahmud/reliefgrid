<?php

namespace App\Http\Requests\Fuel;

use Illuminate\Foundation\Http\FormRequest;

/** Input of FuelEnrolmentController::refill(). */
class RefillFuelEnrolmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('handover', $this->route('enrolment'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'cylinder_serial_out' => ['nullable', 'string', 'max:40'],
            'cylinder_serial_in' => ['nullable', 'string', 'max:40'],
            'reason' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
            'distributed_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }
}
