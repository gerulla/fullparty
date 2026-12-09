<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\User;
use App\Services\Characters\ParticipationVerification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivitySlotAttendanceService
{
    public function __construct(
        private readonly ActivityRosterLock $rosterLock,
        private readonly ActivitySlotStateTokenService $stateTokens,
        private readonly ParticipationVerification $verification,
        private readonly ActivitySlotKind $slotKind,
        private readonly GroupActivityAuditService $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function buildFieldValueSnapshot(ActivitySlot $slot): array
    {
        return $slot->fieldValues
            ->mapWithKeys(fn ($fieldValue) => [
                $fieldValue->field_key => $fieldValue->value,
            ])
            ->all();
    }

    public function ensureActiveAssignments(Activity $activity): void
    {
        $this->rosterLock->run((int) $activity->id, function () use ($activity): void {
            $activity->load(['slots.fieldValues', 'applications', 'slotAssignments']);
            $this->ensureCurrentActiveAssignments($activity);
        });
    }

    private function ensureCurrentActiveAssignments(Activity $activity): void
    {
        $activity->loadMissing([
            'slots',
            'applications',
            'slotAssignments',
        ]);

        $applicationsByCharacter = $activity->applications
            ->filter(fn ($application) => $application->selected_character_id !== null)
            ->keyBy('selected_character_id');

        foreach ($activity->slots as $slot) {
            if (! $slot->assigned_character_id) {
                continue;
            }

            $existingAssignment = $activity->slotAssignments
                ->first(fn (ActivitySlotAssignment $assignment) => $assignment->ended_at === null
                    && (int) $assignment->character_id === (int) $slot->assigned_character_id);

            if ($existingAssignment) {
                if ((int) $existingAssignment->activity_slot_id !== (int) $slot->id) {
                    $existingAssignment->update([
                        'activity_slot_id' => $slot->id,
                    ]);
                }

                continue;
            }

            $application = $applicationsByCharacter->get($slot->assigned_character_id);

            ActivitySlotAssignment::query()->create([
                'activity_id' => $activity->id,
                'group_id' => $activity->group_id,
                'activity_slot_id' => $slot->id,
                'character_id' => $slot->assigned_character_id,
                'application_id' => $application?->id,
                'assignment_source' => $application?->id
                    ? ActivitySlotAssignment::SOURCE_APPLICATION
                    : ActivitySlotAssignment::SOURCE_MANUAL,
                'field_values_snapshot' => $this->buildFieldValueSnapshot($slot),
                'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
                'assigned_at' => $slot->updated_at ?? now(),
                'assigned_by_user_id' => $slot->assigned_by_user_id,
            ]);
        }

        $activity->load('slotAssignments');
    }

    public function moveOrCreateActiveAssignment(
        ActivitySlot $slot,
        int $characterId,
        ?int $applicationId,
        ?int $assignedByUserId,
        ?array $fieldValueSnapshot = null,
    ): void {
        $this->rosterLock->run((int) $slot->activity_id, function () use (
            $slot, $characterId, $applicationId, $assignedByUserId, $fieldValueSnapshot,
        ): void {
            $this->moveOrCreateCurrentActiveAssignment($slot, $characterId, $applicationId,
                $assignedByUserId, $fieldValueSnapshot);
        });
    }

    private function moveOrCreateCurrentActiveAssignment(
        ActivitySlot $slot,
        int $characterId,
        ?int $applicationId,
        ?int $assignedByUserId,
        ?array $fieldValueSnapshot,
    ): void {
        $activity = $slot->activity;

        if (! $activity) {
            return;
        }

        if ($applicationId !== null) {
            ActivitySlotAssignment::query()
                ->where('activity_id', $activity->id)
                ->where('application_id', $applicationId)
                ->where('character_id', '!=', $characterId)
                ->whereNull('ended_at')
                ->update([
                    'ended_at' => now(),
                ]);
        }

        $assignment = ActivitySlotAssignment::query()
            ->where('activity_id', $activity->id)
            ->where('character_id', $characterId)
            ->whereNull('ended_at')
            ->latest('assigned_at')
            ->first();

        if ($assignment) {
            $assignment->update([
                'activity_slot_id' => $slot->id,
                'application_id' => $applicationId,
                'assignment_source' => $applicationId
                    ? ActivitySlotAssignment::SOURCE_APPLICATION
                    : ActivitySlotAssignment::SOURCE_MANUAL,
                'field_values_snapshot' => $fieldValueSnapshot ?? $assignment->field_values_snapshot,
                'assigned_by_user_id' => $assignedByUserId,
            ]);

            return;
        }

        ActivitySlotAssignment::query()->create([
            'activity_id' => $activity->id,
            'group_id' => $activity->group_id,
            'activity_slot_id' => $slot->id,
            'character_id' => $characterId,
            'application_id' => $applicationId,
            'assignment_source' => $applicationId
                ? ActivitySlotAssignment::SOURCE_APPLICATION
                : ActivitySlotAssignment::SOURCE_MANUAL,
            'field_values_snapshot' => $fieldValueSnapshot,
            'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
            'assigned_at' => now(),
            'assigned_by_user_id' => $assignedByUserId,
        ]);
    }

    public function endActiveAssignment(Activity $activity, int $characterId): void
    {
        ActivitySlotAssignment::query()
            ->where('activity_id', $activity->id)
            ->where('character_id', $characterId)
            ->whereNull('ended_at')
            ->update([
                'ended_at' => now(),
            ]);
    }

    public function syncSwappedAssignments(
        ActivitySlot $sourceSlot,
        ActivitySlot $targetSlot,
        ?int $sourceCharacterId,
        ?int $targetCharacterId,
        Collection $applicationsByCharacter,
    ): void {
        if ($sourceCharacterId) {
            $this->moveOrCreateActiveAssignment(
                $targetSlot,
                $sourceCharacterId,
                $applicationsByCharacter->get($sourceCharacterId)?->id,
                $targetSlot->assigned_by_user_id,
                $this->buildFieldValueSnapshot($targetSlot),
            );
        }

        if ($targetCharacterId) {
            $this->moveOrCreateActiveAssignment(
                $sourceSlot,
                $targetCharacterId,
                $applicationsByCharacter->get($targetCharacterId)?->id,
                $sourceSlot->assigned_by_user_id,
                $this->buildFieldValueSnapshot($sourceSlot),
            );
        }
    }

    public function markMissing(ActivitySlot $slot, int $markedByUserId): ?ActivitySlotAssignment
    {
        return $this->rosterLock->forSlot($slot, fn () => $this->markCurrentSlotMissing($slot, $markedByUserId));
    }

    private function markCurrentSlotMissing(ActivitySlot $slot, int $markedByUserId): ?ActivitySlotAssignment
    {
        $activity = $slot->activity;

        if (! $activity || ! $slot->assigned_character_id) {
            return null;
        }

        return DB::transaction(function () use ($activity, $slot, $markedByUserId) {
            $assignment = ActivitySlotAssignment::query()
                ->where('activity_id', $activity->id)
                ->where('character_id', $slot->assigned_character_id)
                ->whereNull('ended_at')
                ->latest('assigned_at')
                ->first();

            if (! $assignment) {
                $assignment = ActivitySlotAssignment::query()->create([
                    'activity_id' => $activity->id,
                    'group_id' => $activity->group_id,
                    'activity_slot_id' => $slot->id,
                    'character_id' => $slot->assigned_character_id,
                    'assignment_source' => ActivitySlotAssignment::SOURCE_MANUAL,
                    'field_values_snapshot' => $this->buildFieldValueSnapshot($slot),
                    'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
                    'assigned_at' => now(),
                    'assigned_by_user_id' => $slot->assigned_by_user_id,
                ]);
            }

            $assignment->update([
                'attendance_status' => ActivitySlotAssignment::STATUS_MISSING,
                'marked_missing_at' => now(),
                'marked_missing_by_user_id' => $markedByUserId,
                'ended_at' => now(),
            ]);
            $this->verification->attendance($slot, $assignment, null);

            $slot->update([
                'assigned_character_id' => null,
                'assigned_by_user_id' => null,
                'application_review_required_application_id' => null,
                'application_review_required_at' => null,
            ]);

            foreach ($slot->fieldValues as $fieldValue) {
                $fieldValue->clearSelection();
            }

            return $assignment->fresh(['character', 'slot']);
        });
    }

    public function checkInSlot(ActivitySlot $slot, int $checkedInByUserId): ?ActivitySlotAssignment
    {
        return $this->markAttendance($slot, $checkedInByUserId, ActivitySlotAssignment::STATUS_CHECKED_IN);
    }

    /** @return Collection<int, ActivitySlot> */
    public function unconfirmedRoster(Activity $activity): Collection
    {
        return $activity->slots()->whereNotNull('assigned_character_id')
            ->with(['assignments' => fn ($query) => $query->whereNull('ended_at'), 'fieldValues'])
            ->get()->filter(function (ActivitySlot $slot) use ($activity): bool {
                $slot->setRelation('activity', $activity);
                $status = $this->stateTokens->resolveActiveAssignment($slot)?->attendance_status;

                return ! $this->slotKind->isBench($slot) && ($status === null || $status === ActivitySlotAssignment::STATUS_ASSIGNED);
            })->values();
    }

    /** @param array<int, string> $expectedSlotStateTokens */
    public function confirmRemainingForCompletion(Activity $activity, User $actor, array $expectedSlotStateTokens): int
    {
        return $this->rosterLock->run($activity->id, function () use ($activity, $actor, $expectedSlotStateTokens): int {
            $activity->refresh();
            abort_unless($activity->canBeCompleted(), 403);
            $slots = $this->unconfirmedRoster($activity);
            foreach ($slots as $slot) {
                $this->stateTokens->assertMatches($slot, $expectedSlotStateTokens[$slot->id] ?? null);
            }
            foreach ($slots as $slot) {
                $this->markCurrentSlotAttendance($slot, $actor->id, ActivitySlotAssignment::STATUS_CHECKED_IN);
            }
            foreach ($slots->groupBy('group_key') as $key => $party) {
                $this->audit->logGroupAttendanceEvent('group_checked_in', $activity, $party->first()->group_label['en'] ?? $key, $actor, [
                    'checked_in_count' => $party->count(),
                    'character_ids' => $party->pluck('assigned_character_id')->all(),
                    'source' => 'completion_review',
                ]);
            }

            return $slots->count();
        });
    }

    public function markLateSlot(ActivitySlot $slot, int $checkedInByUserId): ?ActivitySlotAssignment
    {
        return $this->markAttendance($slot, $checkedInByUserId, ActivitySlotAssignment::STATUS_LATE);
    }

    public function undoCheckInSlot(ActivitySlot $slot): ?ActivitySlotAssignment
    {
        return $this->rosterLock->forSlot($slot, fn () => $this->undoCurrentSlotCheckIn($slot));
    }

    private function undoCurrentSlotCheckIn(ActivitySlot $slot): ?ActivitySlotAssignment
    {
        $activity = $slot->activity;

        if (! $activity || ! $slot->assigned_character_id) {
            return null;
        }

        return DB::transaction(function () use ($activity, $slot) {
            $assignment = ActivitySlotAssignment::query()
                ->where('activity_id', $activity->id)
                ->where('character_id', $slot->assigned_character_id)
                ->whereNull('ended_at')
                ->latest('assigned_at')
                ->first();

            if (! $assignment) {
                $assignment = ActivitySlotAssignment::query()->create([
                    'activity_id' => $activity->id,
                    'group_id' => $activity->group_id,
                    'activity_slot_id' => $slot->id,
                    'character_id' => $slot->assigned_character_id,
                    'assignment_source' => ActivitySlotAssignment::SOURCE_MANUAL,
                    'field_values_snapshot' => $this->buildFieldValueSnapshot($slot),
                    'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
                    'assigned_at' => now(),
                    'assigned_by_user_id' => $slot->assigned_by_user_id,
                ]);
            }

            if (! in_array($assignment->attendance_status, [
                ActivitySlotAssignment::STATUS_CHECKED_IN,
                ActivitySlotAssignment::STATUS_LATE,
            ], true)) {
                return null;
            }

            $assignment->update([
                'activity_slot_id' => $slot->id,
                'field_values_snapshot' => $this->buildFieldValueSnapshot($slot),
                'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
                'checked_in_at' => null,
                'checked_in_by_user_id' => null,
            ]);
            $this->verification->attendance($slot, $assignment, null);

            return $assignment->fresh();
        });
    }

    private function markAttendance(ActivitySlot $slot, int $checkedInByUserId, string $attendanceStatus): ?ActivitySlotAssignment
    {
        return $this->rosterLock->forSlot($slot,
            fn () => $this->markCurrentSlotAttendance($slot, $checkedInByUserId, $attendanceStatus));
    }

    private function markCurrentSlotAttendance(ActivitySlot $slot, int $checkedInByUserId, string $attendanceStatus): ?ActivitySlotAssignment
    {
        $activity = $slot->activity;

        if (! $activity || ! $slot->assigned_character_id) {
            return null;
        }

        return DB::transaction(function () use ($activity, $slot, $checkedInByUserId, $attendanceStatus) {
            $assignment = ActivitySlotAssignment::query()
                ->where('activity_id', $activity->id)
                ->where('character_id', $slot->assigned_character_id)
                ->whereNull('ended_at')
                ->latest('assigned_at')
                ->first();

            if (! $assignment) {
                $assignment = ActivitySlotAssignment::query()->create([
                    'activity_id' => $activity->id,
                    'group_id' => $activity->group_id,
                    'activity_slot_id' => $slot->id,
                    'character_id' => $slot->assigned_character_id,
                    'assignment_source' => ActivitySlotAssignment::SOURCE_MANUAL,
                    'field_values_snapshot' => $this->buildFieldValueSnapshot($slot),
                    'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
                    'assigned_at' => now(),
                    'assigned_by_user_id' => $slot->assigned_by_user_id,
                ]);
            }

            $assignment->update([
                'activity_slot_id' => $slot->id,
                'field_values_snapshot' => $this->buildFieldValueSnapshot($slot),
                'attendance_status' => $attendanceStatus,
                'checked_in_at' => now(),
                'checked_in_by_user_id' => $checkedInByUserId,
            ]);
            $this->verification->attendance($slot, $assignment, $checkedInByUserId);

            return $assignment->fresh();
        });
    }

    /**
     * @return Collection<int, ActivitySlot>
     */
    public function checkInGroup(Activity $activity, string $groupKey, int $checkedInByUserId, array $expectedSlotStateTokens): Collection
    {
        return $this->rosterLock->run((int) $activity->id,
            fn () => $this->checkInCurrentGroup($activity, $groupKey, $checkedInByUserId, $expectedSlotStateTokens));
    }

    private function checkInCurrentGroup(Activity $activity, string $groupKey, int $checkedInByUserId, array $expectedSlotStateTokens): Collection
    {
        $slots = $activity->slots()
            ->with(['activity', 'assignedCharacter', 'fieldValues', 'assignments'])
            ->where('group_key', $groupKey)
            ->whereNotNull('assigned_character_id')
            ->orderBy('sort_order')
            ->get()
            ->reject(fn (ActivitySlot $slot) => $this->stateTokens->resolveActiveAssignment($slot)?->attendance_status
                === ActivitySlotAssignment::STATUS_CHECKED_IN)
            ->values();

        // Validate every remaining target under the roster lock before updating any of them.
        foreach ($slots as $slot) {
            $this->stateTokens->assertMatches($slot, $expectedSlotStateTokens[$slot->id] ?? null);
        }

        if ($slots->isEmpty()) {
            return collect();
        }

        DB::transaction(function () use ($slots, $checkedInByUserId) {
            foreach ($slots as $slot) {
                $this->checkInSlot($slot, $checkedInByUserId);
            }
        });

        return $slots->each->load(['assignedCharacter', 'fieldValues', 'assignments']);
    }

    /**
     * @return array{slots: array<int, ActivitySlot>, assignment: ActivitySlotAssignment}
     */
    public function undoMissing(ActivitySlotAssignment $assignment, int $userId, ActivitySlotBench $slotBench): array
    {
        return $this->rosterLock->run((int) $assignment->activity_id, function () use ($assignment, $userId, $slotBench): array {
            $assignment->setRelations([]);
            $assignment->refresh();

            return $this->undoCurrentMissingAssignment($assignment, $userId, $slotBench);
        });
    }

    private function undoCurrentMissingAssignment(ActivitySlotAssignment $assignment, int $userId, ActivitySlotBench $slotBench): array
    {
        $assignment->loadMissing(['activity.slots.fieldValues', 'application', 'slot.fieldValues']);

        if (
            $assignment->application
            && ! in_array($assignment->application->status, ActivityApplication::ACTIVE_STATUSES, true)
        ) {
            throw ValidationException::withMessages([
                'assignment' => __('groups.activities.management.messages.missing_application_cancelled'),
            ]);
        }

        $activity = $assignment->activity;
        $originalSlot = $assignment->slot;

        if (! $activity || ! $originalSlot) {
            throw ValidationException::withMessages([
                'assignment' => __('errors.the_original_slot_for_this_missing_assignment_could_not_be_found'),
            ]);
        }

        return DB::transaction(function () use ($assignment, $activity, $originalSlot, $userId, $slotBench) {
            $activity->load(['slots.fieldValues', 'slots.assignedCharacter']);
            $fieldValueSnapshot = is_array($assignment->field_values_snapshot)
                ? $assignment->field_values_snapshot
                : [];

            $targetSlot = $activity->slots
                ->first(fn (ActivitySlot $slot) => (int) $slot->id === (int) $originalSlot->id && $slot->assigned_character_id === null);

            $isRestoredToBench = false;

            if (! $targetSlot) {
                $targetSlot = $activity->slots
                    ->first(fn (ActivitySlot $slot) => $slotBench->isBench($slot) && $slot->assigned_character_id === null);

                $isRestoredToBench = $targetSlot !== null;
            }

            if (! $targetSlot) {
                throw ValidationException::withMessages([
                    'assignment' => __('errors.no_space_is_available_to_undo_this_missing_assignment_free_a_bench_slot_first'),
                ]);
            }

            $targetSlot->update([
                'assigned_character_id' => $assignment->character_id,
                'assigned_by_user_id' => $userId,
                'application_review_required_application_id' => null,
                'application_review_required_at' => null,
            ]);

            if ($slotBench->isBench($targetSlot)) {
                foreach ($targetSlot->fieldValues as $fieldValue) {
                    $fieldValue->clearSelection();
                }
            } else {
                foreach ($targetSlot->fieldValues as $fieldValue) {
                    $fieldValue->update([
                        'value' => $fieldValueSnapshot[$fieldValue->field_key] ?? null,
                    ]);
                }
            }

            $assignment->update([
                'activity_slot_id' => $targetSlot->id,
                'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
                'marked_missing_at' => null,
                'marked_missing_by_user_id' => null,
                'ended_at' => null,
                'assigned_by_user_id' => $userId,
            ]);

            if ($assignment->application) {
                $assignment->application->update([
                    'status' => $slotBench->isBench($targetSlot)
                        ? ActivityApplication::STATUS_ON_BENCH
                        : ActivityApplication::STATUS_APPROVED,
                    'reviewed_by_user_id' => $userId,
                    'reviewed_at' => now(),
                ]);
            }

            $targetSlot->load(['assignedCharacter', 'fieldValues', 'assignments']);

            return [
                'slots' => [$targetSlot],
                'assignment' => $assignment->fresh(['character', 'slot']),
            ];
        });
    }
}
