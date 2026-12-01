<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendOnboardingMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * One chat turn of the onboarding conversation (ONB-01.2): a single
     * free-text message, kept short enough for one LLM turn.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'message.required' => 'Escreva uma mensagem para o assistente.',
            'message.string' => 'A mensagem deve ser um texto.',
            'message.max' => 'A mensagem não pode ter mais de 2000 caracteres.',
        ];
    }
}
