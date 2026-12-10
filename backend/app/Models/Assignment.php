<?php

namespace App\Models;

use Database\Factories\AssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Assignment extends Model
{
    /** @use HasFactory<AssignmentFactory> */
    use HasFactory;

    protected $fillable = [
        'draw_id',
        'giver_participant_id',
        'receiver_participant_id',
        'reveal_token',
    ];

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    public function giverParticipant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'giver_participant_id');
    }

    public function receiverParticipant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'receiver_participant_id');
    }

    public function notification(): HasOne
    {
        return $this->hasOne(Notification::class);
    }
}
