<?php

namespace App\Http\Requests\Referrals;

use Illuminate\Foundation\Http\FormRequest;

/** Input of ReferralController::note(). */
class NoteReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('act', $this->route('referral'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['note' => ['required', 'string', 'min:3', 'max:2000']];
    }
}
