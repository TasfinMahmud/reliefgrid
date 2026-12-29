<?php

namespace App\Http\Requests\Household;

use Illuminate\Foundation\Http\FormRequest;

/** Input of TokenController::revoke(). */
class RevokeTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('revokeToken', $this->route('token')->household);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }
}
