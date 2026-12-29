<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DispatchController::assignVehicle(). */
class AssignVehicleDispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('dispatch'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['vehicle_id' => ['required', 'integer', 'exists:vehicles,id']];
    }
}
