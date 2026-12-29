<?php

namespace App\Http\Requests\Reports;

use App\Models\ReportShare;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of ReportController::storeShare(). */
class StoreShareReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ReportShare::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:120'],
            'period' => ['required', Rule::in(array_keys(config('reporting.periods')))],
            'from' => ['nullable', 'date', 'required_if:period,custom'],
            'to' => ['nullable', 'date', 'required_if:period,custom', 'after_or_equal:from'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'expires_in_days' => ['required', 'integer', 'min:1', 'max:'.config('reporting.max_share_expiry_days')],
        ];
    }
}
