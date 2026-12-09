<?php

namespace App\Http\Requests;

use App\Services\PhoneNumberNormalizer;
use Illuminate\Validation\Rule;

class UpdateParticipantRequest extends StoreParticipantRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('phone'))) {
            $this->merge([
                'phone' => app(PhoneNumberNormalizer::class)->normalize($this->input('phone')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => [
                'sometimes',
                'required',
                'string',
                'regex:/^\+[1-9]\d{6,14}$/',
                Rule::unique('participants', 'phone')
                    ->where('draw_id', (int) $this->route('draw'))
                    ->ignore((int) $this->route('participant')),
            ],
        ];
    }
}
