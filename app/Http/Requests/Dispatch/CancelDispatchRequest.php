<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DispatchController::cancel(). */
class CancelDispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('dispatch'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['cancel_reason' => ['required', 'string', 'min:5', 'max:500']];
    }
}
