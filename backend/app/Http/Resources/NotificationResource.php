<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    /**
     * Panel de la organizadora: nunca incluye la asignación ni al
     * receptor; el teléfono va parcialmente oculto.
     *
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
            'phone_masked' => $this->whenLoaded(
                'participant',
                fn (): ?string => '••• '.substr($this->participant->phone, -4)
            ),
            'channel' => $this->channel,
            'provider_message_id' => $this->provider_message_id,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'attempts' => $this->attempts,
            'error_message' => $this->error_message,
            'sent_at' => $this->sent_at?->toISOString(),
            'delivered_at' => $this->delivered_at?->toISOString(),
            'read_at' => $this->read_at?->toISOString(),
            'reveal_url' => $this->whenLoaded('assignment', function (): ?string {
                $token = $this->assignment?->reveal_token;

                return $token ? url('/reveal/'.$token) : null;
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
