<?php

namespace App\Http\Requests\Reports;

use App\Models\ReportShare;
use Illuminate\Foundation\Http\FormRequest;

/** The period and block chosen on the report page, its print view and its export (ReportController). */
class ReportScopeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', ReportShare::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'period' => ['nullable', 'string', 'max:20'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'block' => ['nullable', 'integer'],
        ];
    }
}
