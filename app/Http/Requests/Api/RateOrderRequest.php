<?php

namespace App\Http\Requests\Api;

use App\Models\Rating;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('order'));
    }

    public function rules(): array
    {
        return [
            'stars' => ['required', 'integer', 'between:1,5'],
            'tags' => ['present', 'array', 'max:5'],
            'tags.*' => ['string', 'distinct', Rule::in(Rating::TAGS)],
        ];
    }
}
