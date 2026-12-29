<?php

namespace App\Http\Requests\Shelter;

use Illuminate\Foundation\Http\FormRequest;

class CompleteRepairRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('complete', $this->route('repair'));
    }

    public function rules(): array
    {
        return ['notes' => ['nullable', 'string', 'max:1000']];
    }
}
