<?php

namespace App\Http\Requests\Grievances;

use App\Models\Grievance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of GrievanceController::respond(). */
class RespondGrievanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('respond', $this->route('grievance'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'response_text' => ['required', 'string', 'min:10', 'max:3000'],
            'response_channel' => ['required', Rule::in(array_keys(Grievance::RESPONSE_CHANNELS))],
            // a response cannot have been delivered before the complaint was received (the form works in whole minutes)
            'response_delivered_at' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.$this->route('grievance')->received_at->copy()->startOfMinute()->toDateTimeString()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['response_delivered_at.after_or_equal' => 'The response cannot be dated before the complaint was received ('.$this->route('grievance')->received_at->format('d M Y H:i').').'];
    }
}
