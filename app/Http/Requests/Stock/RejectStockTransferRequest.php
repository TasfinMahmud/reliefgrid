<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

/** Input of StockTransferController::reject(). */
class RejectStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('review', $this->route('transfer'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['review_note' => ['required', 'string', 'max:255']];
    }
}
