<?php

namespace App\Services;

use App\Models\MealMenu;
use App\Models\MealReservation;
use App\Models\MealReservationItem;
use App\Models\Setting;
use App\Models\Student;
use App\Support\ApiError;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Meal reservations.
 *
 * - Requests for a day close on the day before at the cutoff time (20:00 by
 *   default), so the kitchen knows the quantities before it buys and cooks.
 * - One reservation per student, per meal, per date (UNIQUE in the database);
 *   it holds at most two portions in all (two of one dish, or one of each of two).
 * - Only residents with a room can reserve.
 */
class MealService
{
    public function cutoff(): string
    {
        return (string) Setting::get('meal_cutoff');
    }

    /** The moment requests close for a service day. */
    public function deadline($day): CarbonImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $this->cutoff()));

        return CarbonImmutable::parse($day)->startOfDay()->subDay()->setTime($h, $m);
    }

    public function isOpen($day): bool
    {
        return now()->lt($this->deadline($day));
    }

    /**
     * Sets the number of portions of one dish (0 cancels it). Returns the item.
     */
    public function setPortions(Student $student, MealMenu $menu, int $portions): MealReservationItem
    {
        $day = $menu->date->toDateString();
        if (! $student->activeAssignment) {
            throw ApiError::make('mealNoRoom', [], 'Only residents with a room can reserve meals.');
        }
        if (! $this->isOpen($day)) {
            throw ApiError::make('mealClosed', ['time' => $this->cutoff(), 'day' => $day], 'Requests for this day are closed.');
        }
        $max = (int) config('dorm.max_portions');
        if ($portions < 0 || $portions > $max) {
            throw ApiError::make('mealPortions', ['max' => $max], 'Too many portions.');
        }

        return DB::transaction(function () use ($student, $menu, $portions, $day, $max) {
            $reservation = MealReservation::query()->firstOrCreate(
                ['student_id' => $student->id, 'date' => $day, 'meal' => $menu->meal],
                ['status' => 'reserved'],
            );
            $reservation = MealReservation::query()->lockForUpdate()->find($reservation->id);

            $item = MealReservationItem::query()->firstOrNew(['meal_reservation_id' => $reservation->id, 'menu_id' => $menu->id]);
            $others = $reservation->items()->where('status', 'reserved')->where('menu_id', '!=', $menu->id)->sum('portions');
            if ($portions > 0 && $others + $portions > $max) {
                throw ApiError::make('mealMax', ['max' => $max, 'meal' => $menu->meal], 'A meal holds at most '.$max.' portions.');
            }
            if ($portions === 0) {
                if (! $item->exists) {
                    return $item;
                }
                // The last number of portions stays on the row for the history.
                $item->status = 'cancelled';
            } else {
                $item->fill(['portions' => $portions, 'status' => 'reserved']);
            }
            $item->save();

            $reserved = $reservation->items()->where('status', 'reserved')->exists();
            $reservation->update(['status' => $reserved ? 'reserved' : 'cancelled']);

            return $item;
        });
    }

    /** Cancels every dish of a day, while that day is still open. */
    public function clearDay(Student $student, string $day): int
    {
        if (! $this->isOpen($day)) {
            throw ApiError::make('mealClosed', ['time' => $this->cutoff(), 'day' => $day], 'Requests for this day are closed.');
        }

        return DB::transaction(function () use ($student, $day) {
            $ids = MealReservation::query()->where('student_id', $student->id)->whereDate('date', $day)->pluck('id');
            $n = MealReservationItem::query()->whereIn('meal_reservation_id', $ids)->where('status', 'reserved')->update(['status' => 'cancelled']);
            MealReservation::query()->whereIn('id', $ids)->update(['status' => 'cancelled']);

            return $n;
        });
    }

    /** Portions requested for a day: { breakfast, lunch, dinner, total, students }. */
    public function counts(string $day): array
    {
        $rows = MealReservationItem::query()
            ->join('meal_reservations', 'meal_reservations.id', '=', 'meal_reservation_items.meal_reservation_id')
            ->whereDate('meal_reservations.date', $day)
            ->where('meal_reservation_items.status', 'reserved')
            ->get(['meal_reservations.student_id', 'meal_reservations.meal', 'meal_reservation_items.portions']);
        $out = array_fill_keys(array_keys(config('dorm.meals')), 0);
        foreach ($rows as $row) {
            $out[$row->meal] += (int) $row->portions;
        }
        $out['total'] = (int) $rows->sum('portions');
        $out['students'] = $rows->pluck('student_id')->unique()->count();

        return $out;
    }
}
