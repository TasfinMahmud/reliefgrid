<?php

namespace App\Http\Requests\Referrals;

use App\Enums\ReferralUrgency;
use App\Models\Referral;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of ReferralController::store(). */
class StoreReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Referral::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'partner_service_id' => ['required', 'integer', 'exists:partner_services,id'],
            'household_code' => ['nullable', 'string', 'max:20'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'grievance_id' => ['nullable', 'integer'],
            'person_name' => ['required', 'string', 'min:2', 'max:120'],
            'person_age' => ['nullable', 'integer', 'min:0', 'max:120'],
            'person_sex' => ['nullable', Rule::in(['female', 'male', 'other'])],
            'contact' => ['nullable', 'string', 'max:60'],
            'urgency' => ['required', Rule::enum(ReferralUrgency::class)],
            'reason' => ['required', 'string', 'min:10', 'max:3000'],
            'consent_given' => ['accepted'],
            'referred_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['consent_given.accepted' => 'The person must agree to their details being shared with the partner.'];
    }
}
