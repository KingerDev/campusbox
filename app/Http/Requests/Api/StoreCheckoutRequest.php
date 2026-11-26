<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isVerifiedStudent();
    }

    public function rules(): array
    {
        return [
            'business_id' => ['required', 'integer', 'exists:businesses,id'],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.offer_item_id' => ['required', 'integer', 'exists:offer_items,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            // Pre každú skupinu volieb zoznam indexov vybraných možností.
            'lines.*.options' => ['sometimes', 'array', 'max:20'],
            'lines.*.options.*' => ['array', 'max:20'],
            'lines.*.options.*.*' => ['integer', 'min:0', 'max:50'],
            'fulfilment' => ['required', Rule::in(['pickup', 'delivery'])],
            'delivery_address' => ['required_if:fulfilment,delivery', 'nullable', 'string', 'min:5', 'max:255'],
            'payment_method' => ['required', Rule::in(['wallet', 'card'])],
        ];
    }

    public function messages(): array
    {
        return [
            'delivery_address.required_if' => 'Doplň adresu doručenia.',
            'delivery_address.min' => 'Doplň celú adresu doručenia.',
        ];
    }
}
