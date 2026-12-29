<?php

namespace App\Http\Requests\Distribution;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DistributionSessionController::close(). */
class CloseDistributionSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('close', $this->route('session'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['closing_notes' => ['nullable', 'string', 'max:2000']];
    }
}
