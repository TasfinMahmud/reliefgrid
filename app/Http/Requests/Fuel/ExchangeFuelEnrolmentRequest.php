<?php

namespace App\Http\Requests\Fuel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of FuelEnrolmentController::exchange(). */
class ExchangeFuelEnrolmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('handover', $this->route('enrolment'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['exchange', 'return'])],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'cylinder_serial_out' => ['nullable', 'string', 'max:40'],
            'cylinder_serial_in' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
