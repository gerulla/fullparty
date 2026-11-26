<?php

namespace App\Http\Controllers;

use App\Services\Runs\PersonalRunCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MyCalendarController extends Controller
{
    public function __invoke(Request $request, PersonalRunCalendar $calendar): Response|JsonResponse
    {
        $input = $request->validate([
            'start' => ['sometimes', 'date_format:Y-m-d'],
            'month' => ['sometimes', 'date_format:Y-m'],
        ]);
        $anchor = match (true) {
            isset($input['start']) => CarbonImmutable::createFromFormat('!Y-m-d', $input['start'], 'UTC'),
            isset($input['month']) => CarbonImmutable::createFromFormat('!Y-m', $input['month'], 'UTC'),
            default => CarbonImmutable::now('UTC'),
        };
        $start = $anchor->startOfWeek(CarbonImmutable::MONDAY);
        $data = [
            'range_start' => $start->toDateString(),
            'activities' => $calendar->forFourWeeks($request->user(), $start),
        ];

        return $request->wantsJson()
            ? response()->json($data)->header('Cache-Control', 'private, no-store')
            : Inertia::render('Dashboard/Account/MyCalendar', $data);
    }
}
