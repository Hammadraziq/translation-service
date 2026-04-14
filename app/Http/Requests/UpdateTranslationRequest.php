<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTranslationRequest extends FormRequest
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
        $id = (int) $this->route('translation');

        return [
            'key'             => [
                'required',
                'string',
                'max:255',
                Rule::unique('translations', 'key')->ignore($id),
            ],
            'tags'            => ['nullable', 'array'],
            'tags.*'          => ['string', 'max:100'],
            'values'          => ['required', 'array', 'min:1'],
            'values.*.locale' => ['required', 'string', 'max:10'],
            'values.*.value'  => ['required', 'string'],
        ];
    }
}
