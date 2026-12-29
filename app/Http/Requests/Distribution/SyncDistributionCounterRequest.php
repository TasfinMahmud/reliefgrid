<?php

namespace App\Http\Requests\Distribution;

use App\Enums\DistributionExceptionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of DistributionCounterController::sync(). */
class SyncDistributionCounterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('sync', $this->route('session'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'operations' => ['required', 'array', 'min:1', 'max:200'],
            'operations.*.kind' => ['required', Rule::in(['issue', 'exception'])],
            'operations.*.client_uuid' => ['required', 'uuid'],
            'operations.*.token_uid' => ['nullable', 'string', 'max:60'],
            'operations.*.issued_at' => ['nullable', 'date'],
            'operations.*.occurred_at' => ['nullable', 'date'],
            'operations.*.items' => ['nullable', 'array'],
            'operations.*.items.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'operations.*.proxy_name' => ['nullable', 'string', 'max:120'],
            'operations.*.type' => ['nullable', Rule::in(array_keys(DistributionExceptionType::manualOptions()))],
            'operations.*.details' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
