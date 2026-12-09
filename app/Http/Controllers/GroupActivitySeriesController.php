<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Group;
use App\Services\Groups\ManageRecurringRuns;
use App\Services\Groups\RecurringRunSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GroupActivitySeriesController extends Controller
{
    public function show(Group $group, Activity $activity, ManageRecurringRuns $series): JsonResponse
    {
        $this->authorize('manageDashboard', [$activity, $group]);

        return response()->json($series->options($activity));
    }

    public function update(Request $request, Group $group, Activity $activity, ManageRecurringRuns $series): JsonResponse
    {
        $this->authorize('manageDashboard', [$activity, $group]);
        $settings = $request->validate([
            'revision' => ['required', 'string', 'size:64'],
            'mode' => ['required', Rule::in(['count', 'ongoing', 'stop'])],
            'remaining' => ['exclude_unless:mode,count', 'required', 'integer', 'between:1,'.RecurringRunSchedule::MAX_FIXED_OCCURRENCES],
            'scheduled_ahead' => ['exclude_if:mode,stop', 'required', 'integer', 'between:0,'.RecurringRunSchedule::MAX_FIXED_OCCURRENCES],
            'auto_schedule' => ['exclude_if:mode,stop', 'required', 'boolean'],
        ]);
        $series->update($activity, $request->user(), $settings);

        return response()->json(['saved' => true]);
    }
}
