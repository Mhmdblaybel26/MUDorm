<?php

namespace App\Models;

use App\Models\Concerns\HasReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomSwapRequest extends Model
{
    use HasReference;

    protected $fillable = ['requester_id', 'target_id', 'requester_room_id', 'target_room_id', 'reason', 'status', 'note', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function referencePrefix(): string
    {
        return 'SWP-';
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'requester_id')->withTrashed();
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'target_id')->withTrashed();
    }
}
