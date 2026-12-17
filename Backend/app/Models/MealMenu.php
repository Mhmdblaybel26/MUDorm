<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One dish of one meal on one day (main, vegetarian or light). */
class MealMenu extends Model
{
    protected $fillable = ['date', 'meal', 'type', 'name_en', 'name_ar'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /** The requests for this dish (reserved and cancelled). */
    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MealReservationItem::class, 'menu_id');
    }
}
