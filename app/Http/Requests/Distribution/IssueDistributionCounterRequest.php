<?php

namespace App\Http\Requests\Distribution;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DistributionCounterController::issue(). */
class IssueDistributionCounterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('operate', $this->route('session'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token_uid' => ['required', 'string', 'max:60'],
            'client_uuid' => ['nullable', 'uuid'],
            'items' => ['nullable', 'array'],
            'items.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'proxy_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
