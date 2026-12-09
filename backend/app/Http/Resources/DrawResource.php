<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DrawResource extends JsonResource
{
    /**
     * Nunca incluye asignaciones: son privadas del sistema de sorteo.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'event_date' => $this->event_date?->toDateString(),
            'budget' => $this->budget,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'drawn_at' => $this->drawn_at?->toISOString(),
            'participants_count' => $this->participants_count ?? 0,
            'notifications_count' => $this->notifications_count ?? 0,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
