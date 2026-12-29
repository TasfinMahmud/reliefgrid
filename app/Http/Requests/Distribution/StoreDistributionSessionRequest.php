<?php

namespace App\Http\Requests\Distribution;

use App\Models\DistributionSession;
use Illuminate\Foundation\Http\FormRequest;

/** Input of DistributionSessionController::store(). */
class StoreDistributionSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', DistributionSession::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'distribution_point_id' => ['required', 'integer', 'exists:distribution_points,id'],
            'assistance_cycle_id' => ['required', 'integer', 'exists:assistance_cycles,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'session_date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:+30 days'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['session_date.after_or_equal' => 'A session cannot be opened for a past date.'];
    }
}
