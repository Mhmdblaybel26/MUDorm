<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A student's breakfast, lunch or dinner on one day: never more than one per meal and date. */
class MealReservation extends Model
{
    protected $fillable = ['student_id', 'date', 'meal', 'status'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(MealReservationItem::class);
    }
}
