<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'delivery_address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notify_nearby' => ['sometimes', 'boolean'],
            'notify_favorites' => ['sometimes', 'boolean'],
            'notify_reminder' => ['sometimes', 'boolean'],
        ];
    }
}
