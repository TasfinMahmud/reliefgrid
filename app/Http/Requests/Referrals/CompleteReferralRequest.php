<?php

namespace App\Http\Requests\Referrals;

use Illuminate\Foundation\Http\FormRequest;

/** Input of ReferralController::complete(). */
class CompleteReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('act', $this->route('referral'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['outcome' => ['required', 'string', 'min:5', 'max:3000']];
    }
}
