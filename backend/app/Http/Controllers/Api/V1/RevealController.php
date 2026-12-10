<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use Illuminate\Http\JsonResponse;

class RevealController extends Controller
{
    public function show(string $token): JsonResponse
    {
        $assignment = Assignment::query()
            ->where('reveal_token', $token)
            ->with(['draw:id,name,event_date,budget,description', 'giverParticipant:id,name', 'receiverParticipant:id,name'])
            ->firstOrFail();

        return response()->json([
            'data' => [
                'draw_name' => $assignment->draw->name,
                'event_date' => $assignment->draw->event_date?->toDateString(),
                'budget' => $assignment->draw->budget,
                'description' => $assignment->draw->description,
                'giver_name' => $assignment->giverParticipant->name,
                'receiver_name' => $assignment->receiverParticipant->name,
            ],
        ]);
    }
}
