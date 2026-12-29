<?php

namespace App\Http\Requests\Distribution;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DistributionCounterController::verify(). */
class VerifyDistributionCounterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('operate', $this->route('session'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['token_uid' => ['required', 'string', 'max:60']];
    }
}
