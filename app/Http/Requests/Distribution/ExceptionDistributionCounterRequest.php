<?php

namespace App\Http\Requests\Distribution;

use App\Enums\DistributionExceptionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of DistributionCounterController::exception(). */
class ExceptionDistributionCounterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('operate', $this->route('session'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(DistributionExceptionType::manualOptions()))],
            'token_uid' => ['nullable', 'string', 'max:60'],
            'details' => ['required', 'string', 'min:5', 'max:1000'],
            'client_uuid' => ['nullable', 'uuid'],
        ];
    }
}
