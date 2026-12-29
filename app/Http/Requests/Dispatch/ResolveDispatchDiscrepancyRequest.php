<?php

namespace App\Http\Requests\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DispatchDiscrepancyController::resolve(). */
class ResolveDispatchDiscrepancyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('resolve', $this->route('discrepancy'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['resolution_note' => ['required', 'string', 'min:10', 'max:1000']];
    }
}
