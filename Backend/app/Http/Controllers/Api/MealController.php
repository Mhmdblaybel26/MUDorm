<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContentResource;
use App\Http\Resources\MealOrderResource;
use App\Models\MealMenu;
use App\Models\MealReservation;
use App\Models\MealReservationItem;
use App\Models\Setting;
use App\Services\Activity;
use App\Services\MealService;
use App\Support\ApiError;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Meal menus (the office posts the dishes of each day) and meal reservations
 * (students choose up to two portions per meal before the deadline; one
 * reservation per meal and date). All rules are in MealService.
 */
class MealController extends Controller
{
    public function __construct(private MealService $meals) {}

    /** Dishes between ?from and ?to (default: 10 weeks back to 10 weeks ahead). */
    public function menus(Request $request): AnonymousResourceCollection
    {
        [$from, $to] = $this->range($request, 70, 70);
        $query = MealMenu::query()->whereBetween('date', [$from, $to])
            // Portions requested of each dish (the office sees them; a student's own are in /meals/orders).
            ->when($this->isAdmin($request), fn ($q) => $q->withSum(['items as portions' => fn ($i) => $i->where('status', 'reserved')], 'portions'))
            ->orderBy('date')->orderByRaw("FIELD(meal, 'breakfast', 'lunch', 'dinner')")->orderByRaw("FIELD(type, 'main', 'vegetarian', 'light')");

        return $this->paginate($query, ContentResource::class, $request);
    }

    /** Reserved and cancelled dishes; a student only receives their own. */
    public function orders(Request $request): AnonymousResourceCollection
    {
        [$from, $to] = $this->range($request, 70, 14);
        $query = MealReservationItem::query()->with('reservation')
            ->whereHas('reservation', function ($q) use ($request, $from, $to) {
                $q->whereBetween('date', [$from, $to]);
                if (! $this->isAdmin($request)) {
                    $q->where('student_id', $this->student($request)->id);
                }
            })
            ->orderByDesc('id');

        return $this->paginate($query, MealOrderResource::class, $request);
    }

    public function storeMenu(Request $request): JsonResponse
    {
        $data = $this->menuData($request);
        $menu = MealMenu::create($data);
        Activity::log('menu_saved', ['date' => $data['date']]);

        return $this->saved(new ContentResource($menu), 'Dish saved.', 201);
    }

    public function updateMenu(Request $request, MealMenu $menu): JsonResponse
    {
        $data = $this->menuData($request, $menu);
        // Requests belong to a day and a meal, so a dish that was requested keeps both.
        $requested = (int) MealReservationItem::query()->where('menu_id', $menu->id)->where('status', 'reserved')->sum('portions');
        if ($requested && ($data['date'] !== $menu->date->toDateString() || $data['meal'] !== $menu->meal)) {
            throw ApiError::make('menuLocked', ['n' => $requested], 'Students already requested this dish; its day and meal cannot change.', 'date');
        }
        $menu->update($data);
        Activity::log('menu_saved', ['date' => $data['date']]);

        return $this->saved(new ContentResource($menu->fresh()), 'Dish saved.');
    }

    /** Deletes a dish; the requests for it are cancelled. */
    public function destroyMenu(MealMenu $menu): JsonResponse
    {
        DB::transaction(function () use ($menu) {
            $reservations = MealReservationItem::query()->where('menu_id', $menu->id)->pluck('meal_reservation_id');
            MealReservationItem::query()->where('menu_id', $menu->id)->update(['status' => 'cancelled']);
            $menu->delete();
            foreach (MealReservation::query()->whereIn('id', $reservations)->get() as $reservation) {
                $reservation->update(['status' => $reservation->items()->where('status', 'reserved')->exists() ? 'reserved' : 'cancelled']);
            }
        });

        return $this->done('Dish deleted.');
    }

    /** Student: sets the portions of one dish (0 removes it). */
    public function setPortions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'menu_id' => ['required', 'integer', 'exists:meal_menus,id'],
            'portions' => ['required', 'integer', 'min:0', 'max:'.config('dorm.max_portions')],
        ]);
        $item = $this->meals->setPortions($this->student($request), MealMenu::query()->findOrFail($data['menu_id']), (int) $data['portions']);

        return $this->saved($item->exists ? new MealOrderResource($item->load('reservation')) : null, 'Saved.');
    }

    /** Student: cancels every dish of a day that is still open. */
    public function clearDay(Request $request, string $date): JsonResponse
    {
        $n = $this->meals->clearDay($this->student($request), $date);
        \App\Support\DataVersion::touch();

        return $this->done('Cancelled.', ['cancelled' => $n]);
    }

    /** Office: portions per day between ?from and ?to (at most 63 days), per meal and dish. */
    public function summary(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request, 0, 1);
        if (CarbonImmutable::parse($from)->diffInDays($to) > 62) {
            throw ApiError::make('rangeTooLong', ['max' => 63], 'Choose at most 63 days.');
        }
        $days = [];
        for ($day = CarbonImmutable::parse($from); $day->lte($to); $day = $day->addDay()) {
            $days[$day->toDateString()] = $this->meals->counts($day->toDateString());
        }

        return response()->json(['data' => $days]);
    }

    public function cutoff(Request $request): JsonResponse
    {
        $data = $request->validate(['meal_cutoff' => ['required', 'date_format:H:i']]);
        Setting::put('meal_cutoff', $data['meal_cutoff']);
        Activity::log('cutoff_changed', ['time' => $data['meal_cutoff']]);

        return $this->done('Deadline saved.', ['meal_cutoff' => $data['meal_cutoff']]);
    }

    private function menuData(Request $request, ?MealMenu $menu = null): array
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'meal' => ['required', Rule::in(array_keys(config('dorm.meals')))],
            'type' => ['required', Rule::in(config('dorm.menu_types'))],
            'name_en' => ['nullable', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
        ]);
        if (trim((string) ($data['name_en'] ?? '')) === '' && trim((string) ($data['name_ar'] ?? '')) === '') {
            throw ApiError::make('err.required', [], 'Give the dish a name.', 'name');
        }
        $clash = MealMenu::query()->whereDate('date', $data['date'])->where('meal', $data['meal'])->where('type', $data['type'])
            ->when($menu, fn ($q) => $q->where('id', '!=', $menu->id))->exists();
        if ($clash) {
            throw ApiError::make('menuDuplicate', ['type' => $data['type'], 'meal' => $data['meal'], 'day' => $data['date']], 'This meal already has a dish of this type on that day.', 'type');
        }

        return ['date' => $data['date'], 'meal' => $data['meal'], 'type' => $data['type'],
            'name_en' => (string) ($data['name_en'] ?? ''), 'name_ar' => (string) ($data['name_ar'] ?? '')];
    }

    /** [from, to] from the query string, or the given number of days around today. */
    private function range(Request $request, int $back, int $ahead): array
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return [
            $request->input('from', now()->subDays($back)->toDateString()),
            $request->input('to', now()->addDays($ahead)->toDateString()),
        ];
    }
}
