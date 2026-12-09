<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use App\Services\Notifications\AssignmentNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivitySlotDesignationService
{
    public function __construct(
        private readonly ActivitySlotKind $slotKind,
        private readonly ActivitySlotStateTokenService $stateTokens,
        private readonly GroupActivityAuditService $activityAuditService,
        private readonly AssignmentNotificationService $assignmentNotificationService,
    ) {}

    /**
     * @return array<int, ActivitySlot>
     */
    public function markGroupStaffAsRaidLeaders(
        Activity $activity,
        Group $group,
        int $actorUserId,
    ): array {
        $eligibleUserIds = GroupMembership::query()
            ->where('group_id', $group->id)
            ->whereIn('role', [
                GroupMembership::ROLE_ADMIN,
                GroupMembership::ROLE_MODERATOR,
            ])
            ->pluck('user_id')
            ->push($group->owner_id)
            ->filter()
            ->unique()
            ->values();

        if ($eligibleUserIds->isEmpty()) {
            return [];
        }

        $slots = ActivitySlot::query()
            ->with(['activity.group', 'assignedCharacter', 'fieldValues', 'assignments'])
            ->where('activity_id', $activity->id)
            ->whereNotNull('assigned_character_id')
            ->where('is_raid_leader', false)
            ->whereHas('assignedCharacter', fn ($query) => $query->whereIn('user_id', $eligibleUserIds))
            ->get();

        $updatedSlots = [];

        foreach ($slots as $slot) {
            if (! $this->slotKind->isMainRoster($slot)) {
                continue;
            }

            foreach ($this->toggleDesignation($slot, ActivitySlot::DESIGNATION_RAID_LEADER, $actorUserId) as $updatedSlot) {
                $updatedSlots[$updatedSlot->id] = $updatedSlot;
            }
        }

        return array_values($updatedSlots);
    }

    /**
     * @return array<int, ActivitySlot>
     */
    public function toggleDesignation(
        ActivitySlot $slot,
        string $designation,
        int $actorUserId,
        ?string $expectedStateToken = null,
    ): array {
        $activity = $slot->activity;

        if (! $activity instanceof Activity) {
            throw ValidationException::withMessages([
                'slot' => __('errors.slot_activity_missing'),
            ]);
        }

        $column = ActivitySlot::designationColumn($designation);
        if (! in_array($designation, ActivitySlot::availableDesignationsForActivityType($activity->activityType?->slug), true)) {
            throw ValidationException::withMessages([
                'designation' => __('groups.activities.management.messages.designation_unavailable'),
            ]);
        }

        $oppositeDesignation = match ($designation) {
            ActivitySlot::DESIGNATION_HOST => ActivitySlot::DESIGNATION_RAID_LEADER,
            ActivitySlot::DESIGNATION_RAID_LEADER => ActivitySlot::DESIGNATION_HOST,
            default => null,
        };
        $oppositeColumn = $oppositeDesignation ? ActivitySlot::designationColumn($oppositeDesignation) : null;
        $actor = User::query()->find($actorUserId);

        /** @var array{updated_slots: array<int, ActivitySlot>, notifications: array<int, array{slot: ActivitySlot, designation: string, assigned: bool}>} $result */
        $result = DB::transaction(function () use ($slot, $column, $designation, $oppositeColumn, $oppositeDesignation, $actorUserId, $actor, $expectedStateToken) {
            $targetSlot = ActivitySlot::query()
                ->with(['activity.group', 'assignedCharacter', 'fieldValues', 'assignments'])
                ->lockForUpdate()
                ->findOrFail($slot->id);

            if ($expectedStateToken !== null) {
                $this->stateTokens->assertMatches($targetSlot, $expectedStateToken);
            }
            if (! $targetSlot->assigned_character_id) {
                throw ValidationException::withMessages(['slot' => __('errors.only_assigned_roster_slots_can_be_marked_with_run_designations')]);
            }
            if (! isset($this->slotKind->designationColumns($targetSlot)[$designation])) {
                throw ValidationException::withMessages(['slot' => __('errors.slot_designation_unavailable')]);
            }

            $shouldAssignDesignation = ! (bool) $targetSlot->{$column};

            $updatedSlots = [];
            $pendingNotifications = [];

            if ($oppositeColumn !== null && (bool) $targetSlot->{$oppositeColumn} && $shouldAssignDesignation) {
                $targetSlot->update([$oppositeColumn => false]);
                $updatedTargetSlot = $targetSlot->fresh(['activity.group', 'assignedCharacter', 'fieldValues', 'assignments']);

                if ($updatedTargetSlot) {
                    $targetSlot = $updatedTargetSlot;
                    $updatedSlots[$updatedTargetSlot->id] = $updatedTargetSlot;

                    $this->activityAuditService->logRosterEvent(
                        sprintf('%s_cleared', $oppositeDesignation),
                        $updatedTargetSlot,
                        $actor ?? $actorUserId,
                        [
                            'designation' => $oppositeDesignation,
                            'replaced_by_designation' => $designation,
                        ],
                    );

                    if ($updatedTargetSlot->assignedCharacter) {
                        $pendingNotifications[] = [
                            'slot' => $updatedTargetSlot,
                            'designation' => $oppositeDesignation,
                            'assigned' => false,
                        ];
                    }
                }
            }

            $targetSlot->update([$column => $shouldAssignDesignation]);
            $updatedTargetSlot = $targetSlot->fresh(['activity.group', 'assignedCharacter', 'fieldValues', 'assignments']);

            if ($updatedTargetSlot) {
                $updatedSlots[$updatedTargetSlot->id] = $updatedTargetSlot;

                $this->activityAuditService->logRosterEvent(
                    sprintf('%s_%s', $designation, $shouldAssignDesignation ? 'marked' : 'cleared'),
                    $updatedTargetSlot,
                    $actor ?? $actorUserId,
                    [
                        'designation' => $designation,
                    ],
                );

                if ($updatedTargetSlot->assignedCharacter) {
                    $pendingNotifications[] = [
                        'slot' => $updatedTargetSlot,
                        'designation' => $designation,
                        'assigned' => $shouldAssignDesignation,
                    ];
                }
            }

            return [
                'updated_slots' => array_values($updatedSlots),
                'notifications' => $pendingNotifications,
            ];
        });

        foreach ($result['notifications'] as $notification) {
            $slotForNotification = $notification['slot'];
            $character = $slotForNotification->assignedCharacter;

            if (! $character) {
                continue;
            }

            $this->assignmentNotificationService->notifyDesignationChanged(
                $activity,
                $character,
                $slotForNotification,
                $notification['designation'],
                $notification['assigned'],
                $actor ?? $actorUserId,
            );
        }

        return $result['updated_slots'];
    }

    /**
     * @param  iterable<int, ActivitySlot>  $slots
     * @return array<int, ActivitySlot>
     */
    public function clearInvalidDesignations(iterable $slots, mixed $actor = null): array
    {
        $updatedSlots = [];

        foreach ($slots as $slot) {
            $slot->loadMissing(['activity.group', 'assignedCharacter', 'fieldValues', 'assignments']);

            $allowedState = $this->slotKind->designationsForAssignee($slot, $slot->designationState());
            $removedDesignations = collect(ActivitySlot::DESIGNATION_COLUMN_MAP)
                ->filter(fn (string $column) => $slot->{$column} && ! $allowedState[$column])
                ->keys()
                ->values();

            if ($removedDesignations->isEmpty()) {
                continue;
            }

            $slot->update($allowedState);

            $updatedSlot = $slot->fresh(['activity.group', 'assignedCharacter', 'fieldValues', 'assignments']);

            if (! $updatedSlot) {
                continue;
            }

            foreach ($removedDesignations as $designation) {
                $this->activityAuditService->logRosterEvent(
                    sprintf('%s_cleared', $designation),
                    $updatedSlot,
                    $actor,
                    [
                        'designation' => $designation,
                    ],
                );
            }

            $updatedSlots[$updatedSlot->id] = $updatedSlot;
        }

        return array_values($updatedSlots);
    }
}
