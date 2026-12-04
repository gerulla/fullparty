<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\Group;
use App\Services\Groups\ActivityManagementRealtimeService;
use App\Services\Groups\ActivityRosterLock;
use App\Services\Groups\ActivitySlotAttendanceService;
use App\Services\Groups\ActivitySlotBench;
use App\Services\Groups\ActivitySlotDesignationService;
use App\Services\Groups\ActivitySlotKind;
use App\Services\Groups\ActivitySlotRaidPositions;
use App\Services\Groups\ActivitySlotSerializer;
use App\Services\Groups\GroupActivityAuditService;
use App\Services\Notifications\AssignmentNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GroupActivitySlotSwapController extends Controller
{
    public function store(
        Request $request,
        Group $group,
        Activity $activity,
        ActivitySlotBench $slotBench,
        ActivitySlotKind $slotKind,
        GroupActivityAuditService $activityAuditService,
        ActivitySlotAttendanceService $attendanceService,
        ActivitySlotDesignationService $slotDesignationService,
        ActivitySlotSerializer $slotSerializer,
        ActivityRosterLock $rosterLock,
        ActivitySlotRaidPositions $raidPositions,
        AssignmentNotificationService $assignmentNotificationService,
        ActivityManagementRealtimeService $activityManagementRealtimeService,
    ): JsonResponse {
        $this->authorize('manageDashboard', [$activity, $group]);

        if ($activity->isArchived()) {
            abort(403);
        }

        $validated = $request->validate([
            'source_slot_id' => ['required', 'integer'],
            'target_slot_id' => ['required', 'integer', 'different:source_slot_id'],
            'expected_source_slot_state_token' => ['required', 'string'],
            'expected_target_slot_state_token' => ['required', 'string'],
            'raid_position' => ['sometimes', 'required', 'string', 'max:255'],
            'reselection' => ['required_with:character_class_id', 'in:slot,unrestricted'],
            'character_class_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);

        $slots = $activity->slots()
            ->with(['assignedCharacter', 'fieldValues', 'assignments'])
            ->whereIn('id', [
                (int) $validated['source_slot_id'],
                (int) $validated['target_slot_id'],
            ])
            ->get()
            ->keyBy('id');

        /** @var ActivitySlot|null $sourceSlot */
        $sourceSlot = $slots->get((int) $validated['source_slot_id']);
        /** @var ActivitySlot|null $targetSlot */
        $targetSlot = $slots->get((int) $validated['target_slot_id']);

        if (! $sourceSlot || ! $targetSlot) {
            abort(404);
        }

        $sourceIsBench = $slotBench->isBench($sourceSlot);
        $targetIsBench = $slotBench->isBench($targetSlot);
        $sourceCanCarryDesignation = $slotKind->isMainRoster($sourceSlot);
        $targetCanCarryDesignation = $slotKind->isMainRoster($targetSlot);
        $sourceCharacterName = $sourceSlot->assignedCharacter?->name;
        $targetCharacterName = $targetSlot->assignedCharacter?->name;
        $involvedCharacterIds = array_values(array_filter([
            $sourceSlot->assigned_character_id,
            $targetSlot->assigned_character_id,
        ]));

        $rosterLock->run($activity->id, function () use ($rosterLock, $validated, $sourceSlot, $targetSlot, $sourceIsBench, $targetIsBench, $sourceCanCarryDesignation, $targetCanCarryDesignation, $attendanceService, $raidPositions) {
            $rosterLock->refreshSlot($sourceSlot, $validated['expected_source_slot_state_token']);
            $rosterLock->refreshSlot($targetSlot, $validated['expected_target_slot_state_token']);
            abort_if($sourceSlot->activity->isArchived(), 403);

            if (! $sourceSlot->assigned_character_id) {
                throw ValidationException::withMessages([
                    'source_slot_id' => __('errors.only_filled_slots_can_be_dragged'),
                ]);
            }
            if ($sourceIsBench && ! $targetIsBench) {
                throw ValidationException::withMessages([
                    'target_slot_id' => __('errors.moving_a_bench_player_onto_the_main_roster_requires_reassignment_so_slot_fields_can_be_chosen'),
                ]);
            }
            if (! $sourceIsBench && $targetIsBench && $targetSlot->assigned_character_id) {
                throw ValidationException::withMessages([
                    'target_slot_id' => __('errors.roster_and_bench_slots_cannot_be_swapped'),
                ]);
            }

            $fieldOverrides = [];
            if (isset($validated['raid_position']) || isset($validated['reselection'])) {
                if (! $sourceCanCarryDesignation || ! $targetCanCarryDesignation || $targetSlot->assigned_character_id) {
                    throw ValidationException::withMessages([
                        'raid_position' => __('errors.selected_raid_position_values_must_be_valid_options_for_this_field'),
                    ]);
                }
                $fieldOverrides = $raidPositions->reselectedFields($targetSlot, $sourceSlot->assignedCharacter, $validated);
            }
            $sourceAssignment = [
                'assigned_character_id' => $sourceSlot->assigned_character_id,
                'assigned_by_user_id' => $sourceSlot->assigned_by_user_id,
                'application_review_required_application_id' => $sourceSlot->application_review_required_application_id,
                'application_review_required_at' => $sourceSlot->application_review_required_at,
            ];
            $targetAssignment = [
                'assigned_character_id' => $targetSlot->assigned_character_id,
                'assigned_by_user_id' => $targetSlot->assigned_by_user_id,
                'application_review_required_application_id' => $targetSlot->application_review_required_application_id,
                'application_review_required_at' => $targetSlot->application_review_required_at,
            ];
            $sourceDesignationState = $sourceSlot->designationState();
            $targetDesignationState = $targetSlot->designationState();

            $sourceFieldValues = $sourceSlot->fieldValues
                ->mapWithKeys(fn ($fieldValue) => [$fieldValue->field_key => $fieldValue->value])
                ->all();
            $targetFieldValues = $targetSlot->fieldValues
                ->mapWithKeys(fn ($fieldValue) => [$fieldValue->field_key => $fieldValue->value])
                ->all();

            $sourceSlot->update($targetAssignment);
            $targetSlot->update($sourceAssignment);
            $sourceSlot->update($targetAssignment['assigned_character_id'] !== null && $sourceCanCarryDesignation
                ? $targetDesignationState : ActivitySlot::emptyDesignationState());
            $targetSlot->update($sourceAssignment['assigned_character_id'] !== null && $targetCanCarryDesignation
                ? $sourceDesignationState : ActivitySlot::emptyDesignationState());

            $this->syncFieldValues($sourceSlot, $targetFieldValues, $sourceIsBench, $targetIsBench);
            $this->syncFieldValues($targetSlot, array_replace($sourceFieldValues, $fieldOverrides), $targetIsBench, $sourceIsBench);
            $this->syncApplicationStatuses($sourceSlot, $targetSlot, $sourceAssignment['assigned_character_id'], $targetAssignment['assigned_character_id'], $sourceIsBench, $targetIsBench);
            $applicationsByCharacter = $sourceSlot->activity?->applications()
                ->whereIn('selected_character_id', array_filter([
                    $sourceAssignment['assigned_character_id'],
                    $targetAssignment['assigned_character_id'],
                ]))
                ->whereIn('status', ActivityApplication::ACTIVE_STATUSES)
                ->get()
                ->keyBy('selected_character_id') ?? collect();

            $attendanceService->syncSwappedAssignments(
                $sourceSlot,
                $targetSlot,
                $sourceAssignment['assigned_character_id'],
                $targetAssignment['assigned_character_id'],
                $applicationsByCharacter,
            );
        });

        $slotDesignationService->clearInvalidDesignations([$sourceSlot, $targetSlot], $request->user());
        $sourceSlot->load(['assignedCharacter', 'fieldValues', 'assignments']);
        $targetSlot->load(['assignedCharacter', 'fieldValues', 'assignments']);

        $activityAuditService->logRosterEvent(
            'swapped',
            $targetSlot,
            $request->user(),
            [
                'source_slot_label' => $sourceSlot->slot_label['en'] ?? $sourceSlot->slot_key,
                'source_group_label' => $sourceSlot->group_label['en'] ?? $sourceSlot->group_key,
                'source_character_name' => $sourceCharacterName,
                'target_slot_label' => $targetSlot->slot_label['en'] ?? $targetSlot->slot_key,
                'target_group_label' => $targetSlot->group_label['en'] ?? $targetSlot->group_key,
                'target_character_name' => $targetCharacterName,
                ...(isset($validated['raid_position']) ? ['raid_position' => $validated['raid_position']] : []),
                ...(isset($validated['character_class_id']) ? ['character_class_id' => (int) $validated['character_class_id']] : []),
            ],
        );

        if ($activity->status === Activity::STATUS_ASSIGNED && $involvedCharacterIds !== []) {
            $applicationsByCharacter = $activity->applications()
                ->with(['activity.group', 'user', 'selectedCharacter'])
                ->whereIn('selected_character_id', $involvedCharacterIds)
                ->whereIn('status', [
                    ActivityApplication::STATUS_APPROVED,
                    ActivityApplication::STATUS_ON_BENCH,
                ])
                ->get()
                ->keyBy('selected_character_id');

            foreach ([$sourceSlot, $targetSlot] as $slot) {
                if (! $slot->assigned_character_id) {
                    continue;
                }

                $application = $applicationsByCharacter->get($slot->assigned_character_id);

                if ($application) {
                    $assignmentNotificationService->notifyPlacementChanged(
                        $application,
                        $slot,
                        $request->user(),
                    );

                    continue;
                }

                if ($slot->assignedCharacter) {
                    $assignmentNotificationService->notifyManualPlacementChanged(
                        $activity,
                        $slot->assignedCharacter,
                        $slot,
                        $request->user(),
                    );
                }
            }
        }

        $serializedSlots = [
            $slotSerializer->serialize($sourceSlot),
            $slotSerializer->serialize($targetSlot),
        ];

        $activityManagementRealtimeService->broadcastPatch($activity, [
            'updated_slots' => $serializedSlots,
        ]);

        return response()->json([
            'slots' => $serializedSlots,
        ]);
    }

    /**
     * @param  array<string, mixed>  $incomingValues
     */
    private function syncFieldValues(ActivitySlot $slot, array $incomingValues, bool $slotIsBench, bool $incomingIsBench): void
    {
        foreach ($slot->fieldValues as $fieldValue) {
            $fieldValue->update([
                'value' => $slotIsBench || $incomingIsBench
                    ? null
                    : ($incomingValues[$fieldValue->field_key] ?? null),
            ]);
        }
    }

    private function syncApplicationStatuses(
        ActivitySlot $sourceSlot,
        ActivitySlot $targetSlot,
        ?int $sourceCharacterId,
        ?int $targetCharacterId,
        bool $sourceIsBench,
        bool $targetIsBench,
    ): void {
        $activity = $sourceSlot->activity;

        if (! $activity) {
            return;
        }

        $applicationsByCharacter = $activity->applications()
            ->whereIn('selected_character_id', array_filter([$sourceCharacterId, $targetCharacterId]))
            ->whereIn('status', [
                ActivityApplication::STATUS_APPROVED,
                ActivityApplication::STATUS_ON_BENCH,
            ])
            ->get()
            ->groupBy('selected_character_id')
            ->map(fn ($applications) => $applications->sortByDesc('reviewed_at')->first());

        if ($sourceCharacterId) {
            $sourceApplication = $applicationsByCharacter->get($sourceCharacterId);

            if ($sourceApplication) {
                $sourceApplication->update([
                    'status' => $targetIsBench ? ActivityApplication::STATUS_ON_BENCH : ActivityApplication::STATUS_APPROVED,
                    'reviewed_at' => now(),
                ]);
            }
        }

        if ($targetCharacterId) {
            $targetApplication = $applicationsByCharacter->get($targetCharacterId);

            if ($targetApplication) {
                $targetApplication->update([
                    'status' => $sourceIsBench ? ActivityApplication::STATUS_ON_BENCH : ActivityApplication::STATUS_APPROVED,
                    'reviewed_at' => now(),
                ]);
            }
        }
    }
}
