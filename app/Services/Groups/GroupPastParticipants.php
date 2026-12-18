<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\Group;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class GroupPastParticipants
{
    /** The latest placement per character determines attendance, as in the post-run invitation flow. */
    public function attendance(?Group $group = null): Builder
    {
        $rows = DB::table('activity_slot_assignments as a')
            ->join('activities as run', 'run.id', '=', 'a.activity_id')
            ->join('activity_slots as slot', 'slot.id', '=', 'a.activity_slot_id')
            ->join('characters as c', 'c.id', '=', 'a.character_id')
            ->leftJoin('activity_applications as application', 'application.id', '=', 'a.application_id')
            // A transferred character's current owner may differ from the player who attended.
            ->leftJoin('character_transfers as transfer', fn ($join) => $join->where('transfer.id', '=', fn ($q) => $q
                ->from('character_transfer_runs as history')->selectRaw('MIN(history.character_transfer_id)')
                ->whereColumn('history.character_id', 'a.character_id')->whereColumn('history.activity_id', 'a.activity_id')
                ->where('history.category', 'history')))
            ->when($group, fn ($query) => $query->where('run.group_id', $group->id))
            ->where('run.status', Activity::STATUS_COMPLETE)
            ->whereIn('a.attendance_status', [ActivitySlotAssignment::STATUS_CHECKED_IN, ActivitySlotAssignment::STATUS_LATE])
            ->where('slot.slot_kind', '!=', ActivitySlot::SLOT_KIND_BENCH)
            ->where('slot.group_key', '!=', ActivitySlotBench::GROUP_KEY)
            ->where(fn ($q) => $q->whereNull('a.application_id')->orWhereNotIn('application.status', [
                ActivityApplication::STATUS_WITHDRAWN, ActivityApplication::STATUS_DECLINED, ActivityApplication::STATUS_CANCELLED,
            ]))
            ->where('a.id', '=', fn ($q) => $q->from('activity_slot_assignments as latest')->select('latest.id')
                ->whereColumn('latest.activity_id', 'a.activity_id')->whereColumn('latest.character_id', 'a.character_id')
                ->orderByDesc('latest.assigned_at')->orderByDesc('latest.id')->limit(1))
            ->select('a.id as assignment_id', 'a.character_id', 'a.activity_id', 'run.group_id')
            ->selectRaw('COALESCE(run.starts_at, run.completed_at, a.assigned_at) as run_at')
            ->selectRaw('CASE WHEN a.application_id IS NOT NULL OR a.assignment_source = ? THEN application.user_id
                WHEN transfer.id IS NOT NULL THEN transfer.from_user_id ELSE c.user_id END as user_id', [ActivitySlotAssignment::SOURCE_APPLICATION]);

        return DB::query()->fromSub($rows, 'attendance')->whereNotNull('attendance.user_id');
    }
}
