<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTranslationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'key'            => ['required', 'string', 'max:255', 'unique:translations,key'],
            'tags'           => ['nullable', 'array'],
            'tags.*'         => ['string', 'max:100'],
            'values'         => ['required', 'array', 'min:1'],
            'values.*.locale' => ['required', 'string', 'max:10'],
            'values.*.value'  => ['required', 'string'],
        ];
    }
}
