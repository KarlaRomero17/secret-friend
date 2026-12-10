<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use Illuminate\Contracts\View\View;

class RevealPageController extends Controller
{
    public function show(string $token): View
    {
        $assignment = Assignment::query()
            ->where('reveal_token', $token)
            ->with(['draw:id,name,event_date,budget,description', 'giverParticipant:id,name', 'receiverParticipant:id,name'])
            ->firstOrFail();

        return view('reveal', [
            'drawName' => $assignment->draw->name,
            'eventDate' => $assignment->draw->event_date?->format('d/m/Y'),
            'budget' => $assignment->draw->budget,
            'organizerMessage' => $assignment->draw->description,
            'giverName' => $assignment->giverParticipant->name,
            'receiverName' => $assignment->receiverParticipant->name,
        ]);
    }
}
