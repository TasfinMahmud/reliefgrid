<?php

namespace App\Http\Requests\Dispatch;

use App\Enums\DispatchStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of DispatchController::track(). */
class TrackDispatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('track', $this->route('dispatch'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([DispatchStatus::InTransit->value, DispatchStatus::Arrived->value])],
            'location' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
