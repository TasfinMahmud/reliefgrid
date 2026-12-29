<?php

namespace App\Http\Requests\Reforestation;

use Illuminate\Foundation\Http\FormRequest;

/** Input of ReforestationController::close(). */
class CloseReforestationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('plot'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:300']];
    }
}
