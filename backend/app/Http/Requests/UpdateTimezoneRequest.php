<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTimezoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'timezone' => [
                'required',
                'string',
                'timezone',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'timezone.required' => 'Informe o fuso horário.',
            'timezone.string' => 'O fuso horário deve ser um texto.',
            'timezone.timezone' => 'Informe um fuso horário válido.',
        ];
    }
}