<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContentResource;
use App\Http\Resources\FormFieldResource;
use App\Models\ApplicationFormField;
use App\Models\DormRule;
use App\Models\HousingApplication;
use App\Models\RoomAssignment;
use App\Models\Setting;
use App\Support\Term;
use Illuminate\Http\JsonResponse;

/**
 * What the public homepage needs, and the settings every signed-in page reads.
 * Nothing here is private: no names, no records, no counts of people.
 */
class PublicController extends Controller
{
    public function site(): JsonResponse
    {
        $settings = Setting::allValues();

        return response()->json(['data' => [
            'now' => now()->format('Y-m-d\TH:i:s'),
            'term' => Term::current(),
            'meal_cutoff' => $settings['meal_cutoff'],
            'hotline' => $settings['health']['hotline'] ?? '',
            'application_form' => FormFieldResource::collection(ApplicationFormField::ordered()),
            'rules' => ContentResource::collection(DormRule::query()->orderBy('position')->get()),
        ]]);
    }

    /** Settings and reference values for signed-in pages (meal deadline, clinic, academic years). */
    public function settings(): JsonResponse
    {
        $now = Term::current()['year'];
        $years = collect([$now, $now + 1])
            ->merge(HousingApplication::query()->distinct()->pluck('academic_year'))
            ->merge(RoomAssignment::query()->distinct()->pluck('academic_year'))
            ->map(fn ($y) => (int) $y)->unique()->sortDesc()->values();

        return response()->json(['data' => array_merge(Setting::allValues(), [
            'now' => now()->format('Y-m-d\TH:i:s'),
            'term' => Term::current(),
            'academic_years' => $years,
            'application_form' => FormFieldResource::collection(ApplicationFormField::ordered()),
        ])]);
    }
}
