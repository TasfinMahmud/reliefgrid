<?php

namespace App\Http\Requests\Household;

use Illuminate\Foundation\Http\FormRequest;

/** Input of TokenController::lookup(). */
class LookupTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // the route is limited by its middleware
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['token_uid' => ['required', 'string', 'max:64']];
    }
}
