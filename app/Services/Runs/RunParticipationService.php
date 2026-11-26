<?php

namespace App\Services\Runs;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\Character;
use App\Services\Groups\ActivitySlotKind;
use Illuminate\Database\Eloquent\Collection;

final class RunParticipationService
{
    public const ACTIVE_STATUSES = [
        ...ActivityApplication::ACTIVE_STATUSES,
        ActivitySlotAssignment::STATUS_ASSIGNED,
        ActivitySlotAssignment::STATUS_CHECKED_IN,
        ActivitySlotAssignment::STATUS_LATE,
        'filled_in',
    ];

    public function __construct(private readonly ActivitySlotKind $slotKind) {}

    /**
     * Load only the viewer's participation, independently of public applicant previews.
     *
     * @param  Collection<int, Activity>  $activities
     * @return array<int, string>
     */
    public function statusesFor(Collection $activities, ?int $userId): array
    {
        if ($userId === null || $activities->isEmpty()) {
            return [];
        }

        $applications = ActivityApplication::query()
            ->whereIn('activity_id', $activities->modelKeys())
            ->where('user_id', $userId)
            ->where('id', ActivityApplication::query()
                ->from('activity_applications as viewer_application')
                ->select('viewer_application.id')
                ->whereColumn('viewer_application.activity_id', 'activity_applications.activity_id')
                ->where('viewer_application.user_id', $userId)
                // Reapplications supersede withdrawn attempts, regardless of edit time.
                ->orderByRaw('CASE WHEN viewer_application.status = ? THEN 1 ELSE 0 END', [ActivityApplication::STATUS_WITHDRAWN])
                ->orderByDesc('viewer_application.id')->limit(1))
            ->get(['id', 'activity_id', 'selected_character_id', 'status'])->keyBy('activity_id');

        $ownedCharacters = Character::select('id')->where('user_id', $userId);
        // A direct placement may have no application, and older occupied slots have no history row.
        $slotsByRun = ActivitySlot::query()->whereIn('activity_slots.activity_id', $activities->modelKeys())
            ->whereIn('assigned_character_id', $ownedCharacters)
            ->leftJoin('activity_slot_assignments as placement', function ($join) {
                $join->on('placement.activity_slot_id', '=', 'activity_slots.id')
                    ->on('placement.character_id', '=', 'activity_slots.assigned_character_id');
            })
            ->whereNull('placement.ended_at')
            ->orderBy('activity_slots.sort_order')->orderBy('activity_slots.id')
            ->get(['activity_slots.id', 'activity_slots.activity_id', 'assigned_character_id', 'slot_kind', 'group_key',
                'placement.application_id as placement_application_id', 'placement.attendance_status as placement_attendance'])
            ->groupBy('activity_id');

        $pastApplications = $activities->whereIn('id', $applications->keys())->filter(fn ($activity) => $activity->starts_at?->isPast());
        $characterIds = (clone $ownedCharacters)->whereIn('id', $applications->pluck('selected_character_id')->filter());
        $pastApplications->load([
            'slotAssignments' => fn ($query) => $query->whereIn('character_id', $characterIds)
                ->where('id', ActivitySlotAssignment::query()
                    ->from('activity_slot_assignments as latest_assignment')->select('latest_assignment.id')
                    ->whereColumn('latest_assignment.activity_id', 'activity_slot_assignments.activity_id')
                    ->whereColumn('latest_assignment.character_id', 'activity_slot_assignments.character_id')
                    ->orderByDesc('latest_assignment.assigned_at')->orderByDesc('latest_assignment.id')->limit(1))
                ->select('id', 'activity_id', 'character_id', 'activity_slot_id', 'attendance_status', 'ended_at'),
            'slotAssignments.slot:id,slot_kind',
        ]);
        $statuses = [];
        foreach ($activities as $activity) {
            $application = $applications->get($activity->id);
            $slots = $slotsByRun->get($activity->id);
            $history = $activity->starts_at?->isPast() ?? false;
            $linkedSlot = $application && in_array($application->status, ActivityApplication::ACTIVE_STATUSES, true)
                ? $slots?->first(fn ($slot) => (int) $slot->placement_application_id === (int) $application->id
                    && (int) $slot->assigned_character_id === (int) $application->selected_character_id)
                : null;
            $slot = $linkedSlot ?? $slots?->firstWhere('placement_application_id', null);
            if ($slot) {
                $statuses[$activity->id] = $activity->status === Activity::STATUS_CANCELLED ? ActivityApplication::STATUS_CANCELLED
                    : $this->slotStatus($slot, $history ? $slot->placement_attendance : null);
            } elseif ($application) {
                $assignment = $history ? $activity->slotAssignments->firstWhere('character_id', $application->selected_character_id) : null;
                $statuses[$activity->id] = $this->applicationDecision($activity, $application, $assignment);
            }
        }

        return $statuses;
    }

    public function applicationStatus(ActivityApplication $application, bool $history): string
    {
        $activity = $application->activity;
        $assignment = $activity->slotAssignments->firstWhere('character_id', $application->selected_character_id);
        $slot = $activity->slots->firstWhere('assigned_character_id', $application->selected_character_id);

        if ($activity->status !== Activity::STATUS_CANCELLED && $slot && ! $assignment?->ended_at
            && in_array($application->status, ActivityApplication::ACTIVE_STATUSES, true)) {
            return $this->slotStatus($slot, $history ? $assignment?->attendance_status : null);
        }

        return $this->applicationDecision($activity, $application, $history ? $assignment : null);
    }

    public function guestApplicationStatus(ActivityApplication $application, bool $history): string
    {
        // Guests may choose the same Lodestone character. Only this application's placement belongs to this guest.
        $placement = $application->latestPlacement;
        if ($placement?->character_id !== $application->selected_character_id) {
            $placement = null;
        }
        $slot = $placement?->slot;
        if ($application->activity->status !== Activity::STATUS_CANCELLED && $slot && ! $placement->ended_at
            && $slot->assigned_character_id === $application->selected_character_id
            && in_array($application->status, ActivityApplication::ACTIVE_STATUSES, true)) {
            return $this->slotStatus($slot, $history ? $placement->attendance_status : null);
        }

        return $this->applicationDecision($application->activity, $application, $history ? $placement : null);
    }

    private function applicationDecision(Activity $activity, ActivityApplication $application, ?ActivitySlotAssignment $attendance): string
    {
        if ($activity->status === Activity::STATUS_CANCELLED) {
            return ActivityApplication::STATUS_CANCELLED;
        }

        // Missing players leave the roster, but their ended assignment retains attendance.
        if (in_array($attendance?->attendance_status, [ActivitySlotAssignment::STATUS_MISSING, ActivitySlotAssignment::STATUS_LATE, ActivitySlotAssignment::STATUS_CHECKED_IN], true)) {
            return $attendance->attendance_status === ActivitySlotAssignment::STATUS_CHECKED_IN && $attendance->slot?->slot_kind === ActivitySlot::SLOT_KIND_FILL_IN
                ? 'filled_in' : $attendance->attendance_status;
        }

        // An active application without a current placement is still waiting for a seat.
        return in_array($application->status, ActivityApplication::ACTIVE_STATUSES, true)
            ? ActivityApplication::STATUS_PENDING
            : $application->status;
    }

    private function slotStatus(ActivitySlot $slot, ?string $attendance = null): string
    {
        return match (true) {
            in_array($attendance, [ActivitySlotAssignment::STATUS_LATE, ActivitySlotAssignment::STATUS_MISSING], true) => $attendance,
            $this->slotKind->isFillIn($slot) => 'filled_in',
            $attendance === ActivitySlotAssignment::STATUS_CHECKED_IN => $attendance,
            $this->slotKind->isBench($slot) => ActivityApplication::STATUS_ON_BENCH,
            default => ActivitySlotAssignment::STATUS_ASSIGNED,
        };
    }
}
