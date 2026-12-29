<?php

namespace App\Http\Requests\Damage;

use Illuminate\Foundation\Http\FormRequest;

/** Input of DamageAssessmentController::addPhotos(). */
class AddPhotosDamageAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('assessment'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['photos' => ['required', 'array', 'min:1'], 'photos.*' => ['image', 'max:'.config('damage.photo_max_kb')]];
    }
}
