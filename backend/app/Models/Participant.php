<?php

namespace App\Models;

use Database\Factories\ParticipantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Participant extends Model
{
    /** @use HasFactory<ParticipantFactory> */
    use HasFactory;

    protected $fillable = [
        'draw_id',
        'name',
        'phone',
    ];

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    /**
     * Participantes a los que este participante no debe regalarle.
     */
    public function exclusionsGiven(): HasMany
    {
        return $this->hasMany(DrawExclusion::class, 'participant_id');
    }

    /**
     * Participantes que tienen excluido a este participante.
     */
    public function exclusionsReceived(): HasMany
    {
        return $this->hasMany(DrawExclusion::class, 'excluded_participant_id');
    }

    public function assignmentsGiven(): HasMany
    {
        return $this->hasMany(Assignment::class, 'giver_participant_id');
    }

    public function assignmentsReceived(): HasMany
    {
        return $this->hasMany(Assignment::class, 'receiver_participant_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }
}
