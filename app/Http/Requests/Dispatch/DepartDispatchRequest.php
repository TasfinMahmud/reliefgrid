<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DispatchController::depart(). */
class DepartDispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('depart', $this->route('dispatch'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['nullable', 'string', 'max:500']];
    }
}
