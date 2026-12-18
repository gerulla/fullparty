<?php

namespace App\Services\Users;

use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Services\Groups\ActivitySlotBench;
use App\Services\Groups\ActivitySlotKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AccountApplicationSearch
{
    public function apply(Builder $query, string $search): void
    {
        $pattern = '%'.$search.'%';
        $locale = app()->getLocale();
        $matchingStates = [];
        foreach (__('runs.participation.statuses') as $key => $label) {
            if (str_contains(mb_strtolower($label.' '.$key), mb_strtolower($search))) {
                $matchingStates[] = $key;
            }
        }

        $query->where(function (Builder $match) use ($pattern, $locale, $matchingStates) {
            $match->whereLike('applicant_character_name', $pattern)
                ->orWhereHas('selectedCharacter', fn ($character) => $character->whereLike('name', $pattern))
                ->orWhereHas('activity', function ($run) use ($pattern, $locale) {
                    $run->whereLike('title', $pattern)->orWhereLike('target_prog_point_key', $pattern)
                        ->orWhereHas('group', fn ($group) => $group->whereLike('name', $pattern))
                        ->orWhereHas('activityTypeVersion', function ($version) use ($pattern, $locale) {
                            $version->whereLike("name->{$locale}", $pattern)->orWhereLike('name->en', $pattern);
                            // Match only the selected target in this version's localized progress-point list.
                            $points = DB::getDriverName() === 'pgsql'
                                ? "jsonb_array_elements(CAST(prog_points AS jsonb)) AS p(value) WHERE p.value->>'key' = activities.target_prog_point_key AND LOWER(CAST(p.value->'label' AS text)) LIKE ?"
                                : "json_each(prog_points) AS p WHERE json_extract(p.value, '$.key') = activities.target_prog_point_key AND LOWER(json_extract(p.value, '$.label')) LIKE ?";
                            $version->orWhereRaw("EXISTS (SELECT 1 FROM {$points})", [mb_strtolower($pattern)]);
                        });
                })
                ->orWhereExists(fn ($assignment) => $assignment->selectRaw('1')->from('activity_slot_assignments')
                    ->whereColumn('application_id', 'activity_applications.id')->whereNull('ended_at')
                    ->whereRaw('LOWER(CAST(field_values_snapshot AS text)) LIKE ?', [mb_strtolower($pattern)]));

            if ($matchingStates !== []) {
                $this->matchStatus($match, $matchingStates);
            }
        });
    }

    private function matchStatus(Builder $match, array $states): void
    {
        $match->orWhereIn('status', array_intersect($states, ['withdrawn', 'declined', 'cancelled']));
        if (in_array('cancelled', $states, true)) {
            $match->orWhereHas('activity', fn ($run) => $run->where('status', 'cancelled'));
        }

        $placement = fn ($slots) => $slots->whereColumn('assigned_character_id', 'activity_applications.selected_character_id');
        $match->orWhere(function ($live) use ($states, $placement) {
            $live->whereIn('status', ActivityApplication::ACTIVE_STATUSES)
                ->whereHas('activity', fn ($run) => $run->where('status', '!=', 'cancelled'))
                ->where(function ($decision) use ($states, $placement) {
                    $decision->whereRaw('1 = 0');
                    if (in_array('pending', $states, true)) {
                        $decision->orWhereDoesntHave('activity.slots', $placement);
                    }
                    if (in_array('assigned', $states, true)) {
                        $decision->orWhereHas('activity.slots', fn ($slots) => ActivitySlotKind::mainRosterQuery($placement($slots)));
                    }
                    if (in_array('on_bench', $states, true)) {
                        $decision->orWhereHas('activity.slots', fn ($slots) => $placement($slots)->where(fn ($kind) => $kind
                            ->where('slot_kind', ActivitySlot::SLOT_KIND_BENCH)->orWhere('group_key', ActivitySlotBench::GROUP_KEY)));
                    }
                    if (in_array('filled_in', $states, true)) {
                        $decision->orWhereHas('activity.slots', fn ($slots) => $placement($slots)->where('slot_kind', ActivitySlot::SLOT_KIND_FILL_IN));
                    }
                    $decision->orWhereExists(fn ($history) => $history->selectRaw('1')->from('activity_slot_assignments')
                        ->whereColumn('application_id', 'activity_applications.id')
                        ->whereIn('attendance_status', array_intersect($states, ['checked_in', 'missing', 'late'])));
                });
        });
    }
}
