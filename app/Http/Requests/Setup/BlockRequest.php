<?php

namespace App\Http\Requests\Setup;

use App\Models\Block;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of BlockController::store() and update(). */
class BlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        $existing = $this->route('block');

        return $existing ? $this->user()->can('update', $existing) : $this->user()->can('create', Block::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', Rule::unique('blocks', 'code')->ignore($this->route('block')?->id)],
            'name' => ['required', 'string', 'max:100'],
            'camp' => ['nullable', 'string', 'max:100'],
            'sector' => ['nullable', 'string', 'max:50'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'estimated_population' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
