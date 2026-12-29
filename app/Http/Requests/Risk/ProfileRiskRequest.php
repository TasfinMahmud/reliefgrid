<?php

namespace App\Http\Requests\Risk;

use App\Models\BlockRiskProfile;
use App\Models\BlockRiskScore;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of RiskController::profile(). */
class ProfileRiskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('record', BlockRiskScore::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'slope_degrees' => ['required', 'numeric', 'min:0', 'max:80'],
            'height_above_stream_m' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'distance_to_stream_m' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'drainage' => ['required', Rule::in(array_keys(BlockRiskProfile::DRAINAGE))],
            'vegetation_cover' => ['required', Rule::in(array_keys(BlockRiskProfile::VEGETATION))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
