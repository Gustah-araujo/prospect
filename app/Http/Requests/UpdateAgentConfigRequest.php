<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAgentConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Manual edit of the agent identity (CONF-01): the three mandatory
     * fields the agent needs before it can act on behalf of the user.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'service_description' => ['required', 'string', 'max:5000'],
            'niches' => ['required', 'string', 'max:5000'],
            'tone_summary' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'service_description.required' => 'O campo descrição do serviço é obrigatório.',
            'service_description.max' => 'A descrição do serviço não pode ter mais de 5000 caracteres.',
            'niches.required' => 'O campo nichos é obrigatório.',
            'niches.max' => 'Os nichos não podem ter mais de 5000 caracteres.',
            'tone_summary.required' => 'O campo tom de conversa é obrigatório.',
            'tone_summary.max' => 'O tom de conversa não pode ter mais de 5000 caracteres.',
        ];
    }
}
