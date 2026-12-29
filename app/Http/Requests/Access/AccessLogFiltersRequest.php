<?php

namespace App\Http\Requests\Access;

use App\Models\DataAccessFlag;
use Illuminate\Foundation\Http\FormRequest;

/** The filters of the access log and of its export (DataAccessController::log() and export()). */
class AccessLogFiltersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->routeIs('access.log.export') ? 'export' : 'viewAny', DataAccessFlag::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'max:60'],
            'q' => ['nullable', 'string', 'max:40'],
            'sensitive' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ];
    }
}
