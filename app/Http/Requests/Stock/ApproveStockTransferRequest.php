<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

/** Input of StockTransferController::approve(). */
class ApproveStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('review', $this->route('transfer'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['review_note' => ['nullable', 'string', 'max:255']];
    }
}
