<?php

namespace App\Http\Requests\Preparedness;

use App\Models\EvacuationSite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of EvacuationSiteController::store() and update(). */
class EvacuationSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $existing = $this->route('site');

        return $existing ? $this->user()->can('update', $existing) : $this->user()->can('create', EvacuationSite::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', Rule::unique('evacuation_sites', 'code')->ignore($this->route('site')?->id)],
            'name' => ['required', 'string', 'max:120'],
            'block_id' => ['required', 'integer', 'exists:blocks,id'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'],
            'facilities' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
