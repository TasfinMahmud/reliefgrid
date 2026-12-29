<?php

namespace App\Http\Requests\Setup;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Input of ItemController::store() and update(). */
class ItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $existing = $this->route('item');

        return $existing ? $this->user()->can('update', $existing) : $this->user()->can('create', Item::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('items', 'code')->ignore($this->route('item')?->id)],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(array_keys(Item::CATEGORIES))],
            'unit' => ['required', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
