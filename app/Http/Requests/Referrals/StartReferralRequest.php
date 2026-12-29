<?php

namespace App\Http\Requests\Referrals;

use Illuminate\Foundation\Http\FormRequest;

/** Input of ReferralController::start(). */
class StartReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('act', $this->route('referral'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['nullable', 'string', 'max:2000']];
    }
}
