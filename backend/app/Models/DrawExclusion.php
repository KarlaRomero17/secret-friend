<?php

namespace App\Models;

use Database\Factories\DrawExclusionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DrawExclusion extends Model
{
    /** @use HasFactory<DrawExclusionFactory> */
    use HasFactory;

    protected $fillable = [
        'draw_id',
        'participant_id',
        'excluded_participant_id',
    ];

    public function draw(): BelongsTo
    {
        return $this->belongsTo(Draw::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function excludedParticipant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'excluded_participant_id');
    }
}
