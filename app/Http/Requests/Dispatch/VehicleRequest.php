<?php

namespace App\Http\Requests\Dispatch;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of VehicleController::store() and update(). */
class VehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $existing = $this->route('vehicle');

        return $existing ? $this->user()->can('update', $existing) : $this->user()->can('create', Vehicle::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'registration_number' => ['required', 'string', 'max:30', Rule::unique('vehicles', 'registration_number')->ignore($this->route('vehicle')?->id)],
            'type' => ['required', Rule::in(array_keys(Vehicle::TYPES))],
            'capacity_kg' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'driver_name' => ['nullable', 'string', 'max:120'],
            'driver_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+ \-]{6,30}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['driver_phone.regex' => 'Enter a valid phone number (digits, spaces, + or -).'];
    }
}
