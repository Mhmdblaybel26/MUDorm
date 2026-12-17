<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The monthly cleanliness and discipline scores of a room (1 to 10). */
class RoomRating extends Model
{
    protected $fillable = ['room_id', 'period', 'cleanliness', 'discipline', 'comment', 'rated_by'];

    protected function casts(): array
    {
        return ['cleanliness' => 'integer', 'discipline' => 'integer'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
