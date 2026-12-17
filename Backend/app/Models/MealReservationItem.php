<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One dish inside a meal reservation, with its number of portions. */
class MealReservationItem extends Model
{
    protected $fillable = ['meal_reservation_id', 'menu_id', 'portions', 'status'];

    protected function casts(): array
    {
        return ['portions' => 'integer'];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(MealReservation::class, 'meal_reservation_id');
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(MealMenu::class, 'menu_id');
    }
}
