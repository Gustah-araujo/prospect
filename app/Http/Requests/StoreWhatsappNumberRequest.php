<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreWhatsappNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * O número em si não é digitado: ele é descoberto pela Evolution depois
     * do pareamento. O usuário só dá um rótulo para o número.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'label.required' => 'O campo nome do número é obrigatório.',
            'label.max' => 'O nome do número não pode ter mais de 255 caracteres.',
        ];
    }
}
