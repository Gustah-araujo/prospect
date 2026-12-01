<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\LeadCycleStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveLeadRequest extends FormRequest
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
            'cycle_status' => [
                'required',
                Rule::in(array_map(
                    static fn (LeadCycleStatus $status): string => $status->value,
                    LeadCycleStatus::cases(),
                )),
            ],
            'position' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * The validated cycle status as its enum (validation guarantees a valid
     * value).
     */
    public function cycleStatus(): LeadCycleStatus
    {
        $cycleStatus = $this->validated('cycle_status');

        assert(is_string($cycleStatus));

        return LeadCycleStatus::from($cycleStatus);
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
            'cycle_status.required' => 'O status do ciclo é obrigatório.',
            'cycle_status.in' => 'Status do ciclo inválido.',
            'position.required' => 'A posição é obrigatória.',
            'position.integer' => 'A posição deve ser um número inteiro.',
            'position.min' => 'A posição não pode ser negativa.',
        ];
    }
}
