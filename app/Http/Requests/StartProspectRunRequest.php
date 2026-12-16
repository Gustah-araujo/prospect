<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Dispatches a prospecting run. Both fields are optional: when omitted the
 * controller falls back to the user's saved ProspectConfig, so the Agents
 * screen can dispatch straight from the persisted configuration.
 */
class StartProspectRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'city' => ['nullable', 'string', 'max:255'],
            'keywords' => ['nullable', 'array', 'max:50'],
            'keywords.*' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'city.max' => 'A cidade não pode ter mais de 255 caracteres.',
            'keywords.max' => 'Informe no máximo 50 nichos.',
        ];
    }
}
