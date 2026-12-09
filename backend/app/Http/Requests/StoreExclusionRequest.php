<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExclusionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $drawId = (int) $this->route('draw');

        $belongsToDraw = Rule::exists('participants', 'id')
            ->where(fn ($query) => $query->where('draw_id', $drawId));

        return [
            'participant_id' => [
                'required',
                'integer',
                $belongsToDraw,
                Rule::unique('draw_exclusions', 'participant_id')
                    ->where('draw_id', $drawId)
                    ->where('excluded_participant_id', (int) $this->input('excluded_participant_id')),
            ],
            'excluded_participant_id' => [
                'required',
                'integer',
                'different:participant_id',
                $belongsToDraw,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'participant_id.required' => 'Selecciona el participante.',
            'excluded_participant_id.required' => 'Selecciona el participante excluido.',
            'excluded_participant_id.different' => 'Un participante no puede excluirse a sí mismo.',
            'participant_id.exists' => 'El participante no pertenece a este sorteo.',
            'participant_id.unique' => 'Esta restricción ya existe en este sorteo.',
            'excluded_participant_id.exists' => 'El participante excluido no pertenece a este sorteo.',
        ];
    }
}
