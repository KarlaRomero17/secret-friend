<?php

namespace App\Models;

use App\Enums\DrawStatus;
use Database\Factories\DrawFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Draw extends Model
{
    /** @use HasFactory<DrawFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'description',
        'event_date',
        'budget',
        'status',
        'drawn_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'budget' => 'decimal:2',
            'status' => DrawStatus::class,
            'drawn_at' => 'datetime',
        ];
    }

    public function isDrawn(): bool
    {
        return $this->drawn_at !== null || in_array(
            $this->status,
            [DrawStatus::Drawn, DrawStatus::Notifying, DrawStatus::Finished],
            true
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function exclusions(): HasMany
    {
        return $this->hasMany(DrawExclusion::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }
}
