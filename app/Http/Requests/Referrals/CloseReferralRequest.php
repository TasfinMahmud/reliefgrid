<?php

namespace App\Http\Requests\Referrals;

use Illuminate\Foundation\Http\FormRequest;

/** Input of ReferralController::close(). */
class CloseReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('close', $this->route('referral'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:3000']];
    }
}
