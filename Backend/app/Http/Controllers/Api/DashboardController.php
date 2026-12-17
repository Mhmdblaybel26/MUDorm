<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardStats;
use App\Services\MealService;
use Illuminate\Http\JsonResponse;

/** The console's figures, calculated from the database on every request. */
class DashboardController extends Controller
{
    public function index(DashboardStats $stats, MealService $meals): JsonResponse
    {
        $tomorrow = now()->addDay()->toDateString();

        return response()->json(['data' => $stats->all() + [
            'meals' => [
                'tomorrow' => $tomorrow,
                'counts' => $meals->counts($tomorrow),
                'open' => $meals->isOpen($tomorrow),
            ],
        ]]);
    }
}
