<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Manual edit of the prospecting configuration (Agents screen): the city,
 * niches and scraper parameters a prospecting run uses by default.
 */
class UpdateProspectConfigRequest extends FormRequest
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
            'city' => ['required', 'string', 'max:255'],
            'keywords' => ['required', 'array', 'min:1', 'max:50'],
            'keywords.*' => ['required', 'string', 'max:255', 'distinct'],
            'params.depth' => ['required', 'integer', 'min:1', 'max:50'],
            'params.email' => ['required', 'boolean'],
            'params.fast_mode' => ['required', 'boolean'],
            'params.extra_reviews' => ['required', 'boolean'],
            'params.max_time' => ['required', 'integer', 'min:30', 'max:3600'],
            'params.lang' => ['required', 'string', 'in:pt'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'city.required' => 'Informe a cidade da prospecção.',
            'city.max' => 'A cidade não pode ter mais de 255 caracteres.',
            'keywords.required' => 'Informe ao menos um nicho.',
            'keywords.min' => 'Informe ao menos um nicho.',
            'keywords.max' => 'Informe no máximo 50 nichos.',
            'keywords.*.required' => 'Os nichos não podem ficar em branco.',
            'keywords.*.distinct' => 'Os nichos não podem se repetir.',
            'params.depth.required' => 'Informe a profundidade da busca.',
            'params.depth.between' => 'A profundidade deve estar entre 1 e 50.',
            'params.max_time.required' => 'Informe o tempo máximo do job.',
            'params.max_time.between' => 'O tempo máximo deve estar entre 30 e 3600 segundos.',
            'params.lang.in' => 'Idioma não suportado.',
        ];
    }
}
