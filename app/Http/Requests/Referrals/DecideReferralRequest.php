<?php

namespace App\Http\Requests\Referrals;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of ReferralController::decide(). */
class DecideReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('act', $this->route('referral'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['decision' => ['required', Rule::in(['accepted', 'declined'])], 'feedback' => ['nullable', 'string', 'max:2000']];
    }
}
