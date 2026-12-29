<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DispatchController::receive(). */
class ReceiveDispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('receive', $this->route('dispatch'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'received_by_name' => ['required', 'string', 'max:120'],
            'received' => ['required', 'array'],
            'received.*' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'condition' => ['nullable', 'array'],
            'condition.*' => ['nullable', 'string', 'max:255'],
            'receipt_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
