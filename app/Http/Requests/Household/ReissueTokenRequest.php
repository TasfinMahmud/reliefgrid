<?php

namespace App\Http\Requests\Household;

use Illuminate\Foundation\Http\FormRequest;

/** Input of TokenController::reissue(). */
class ReissueTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reissueToken', $this->route('household'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
            'outcome' => ['required', 'in:lost,revoked'],
        ];
    }
}
