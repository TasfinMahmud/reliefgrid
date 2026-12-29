<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DispatchController::addLine(). */
class AddLineDispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('dispatch'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'stock_batch_id' => ['required', 'integer', 'exists:stock_batches,id'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:10000000'],
        ];
    }
}
