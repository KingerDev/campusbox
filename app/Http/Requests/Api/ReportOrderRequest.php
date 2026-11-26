<?php

namespace App\Http\Requests\Api;

use App\Models\OrderReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('order'));
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::in(array_keys(OrderReport::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
