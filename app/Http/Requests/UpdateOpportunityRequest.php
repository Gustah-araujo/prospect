<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Same field set as StoreOpportunityRequest: title, contact and value are
     * always fully re-submitted by the edit dialog.
     *
     * @return array<string, list<string|\Stringable>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            // Scoped `exists` (not a plain one): a foreign contact id fails
            // ownership validation at the field level — no existence leak.
            'contact_id' => [
                'required',
                'string',
                Rule::exists('contacts', 'id')->where('user_id', (string) $this->user()?->id),
            ],
            'value' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'O campo título é obrigatório.',
            'title.max' => 'O título não pode ter mais de 255 caracteres.',
            'contact_id.required' => 'O campo contato é obrigatório.',
            'contact_id.exists' => 'O contato informado não pertence a você.',
            'value.numeric' => 'Informe um valor decimal válido.',
            'value.min' => 'O valor não pode ser negativo.',
            'value.max' => 'O valor não pode ser maior que 9999999999.99.',
        ];
    }
}
