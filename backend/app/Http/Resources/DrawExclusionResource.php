<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DrawExclusionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'draw_id' => $this->draw_id,
            'participant_id' => $this->participant_id,
            'participant_name' => $this->whenLoaded(
                'participant',
                fn (): ?string => $this->participant->name
            ),
            'excluded_participant_id' => $this->excluded_participant_id,
            'excluded_participant_name' => $this->whenLoaded(
                'excludedParticipant',
                fn (): ?string => $this->excludedParticipant->name
            ),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
