<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class StoreActivityExecutionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'executed_at' => [
                'required',
                'date',
                function ($attribute, $value, $fail) {
                    if (!is_string($value)) {
                        $fail('Informe uma data e horário válidos no formato ISO 8601.');
                        return;
                    }

                    if (!preg_match(
                        '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/',
                        $value
                    )) {
                        $fail('Informe uma data e horário válidos no formato ISO 8601 com fuso horário.');
                        return;
                    }

                    try {
                        $date = Carbon::parse($value)->utc();
                    } catch (\Throwable $exception) {
                        $fail('Informe uma data e horário válidos.');
                        return;
                    }

                    if ($date->greaterThan(Carbon::now('UTC'))) {
                        $fail('A data da execução não pode ser futura.');
                    }
                },
            ],

            'activity_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
            'deleted_at' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'executed_at.required' => 'Informe quando a atividade foi executada.',
            'executed_at.date' => 'Informe uma data e horário válidos.',
            'executed_at.before_or_equal' => 'A data da execução não pode ser futura.',

            'activity_id.prohibited' => 'A atividade é identificada pela rota.',
            'user_id.prohibited' => 'O usuário é identificado automaticamente.',
            'created_at.prohibited' => 'A data do registro é definida pelo sistema.',
            'updated_at.prohibited' => 'A data de atualização é definida pelo sistema.',
            'deleted_at.prohibited' => 'O estado de exclusão é controlado pelo sistema.',
        ];
    }
}
