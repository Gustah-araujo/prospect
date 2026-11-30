<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\OpportunityStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveOpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string|\Stringable>>
     */
    public function rules(): array
    {
        return [
            'stage' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (OpportunityStage $stage): string => $stage->value,
                    OpportunityStage::cases(),
                )),
            ],
            'position' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * The validated stage as its enum (validation guarantees a valid value).
     */
    public function stage(): OpportunityStage
    {
        $stage = $this->validated('stage');

        assert(is_string($stage));

        return OpportunityStage::from($stage);
    }

    /**
     * The validated target position as integer (form payloads may arrive as
     * strings — `integer` handles both).
     */
    public function position(): int
    {
        return $this->integer('position');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stage.required' => 'O estágio é obrigatório.',
            'stage.in' => 'Estágio inválido.',
            'position.required' => 'A posição é obrigatória.',
            'position.integer' => 'A posição deve ser um número inteiro.',
            'position.min' => 'A posição não pode ser negativa.',
        ];
    }
}
