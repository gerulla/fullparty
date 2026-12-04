<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\User;
use App\Services\Notifications\AssignmentNotificationService;
use Illuminate\Validation\ValidationException;

final class ActivitySlotFieldReselectionService
{
    public function __construct(
        private readonly ActivityRosterLock $lock,
        private readonly ActivitySlotRaidPositions $choices,
        private readonly ActivitySlotKind $kind,
        private readonly ActivitySlotStateTokenService $state,
        private readonly ActivitySlotAttendanceService $attendance,
        private readonly GroupActivityAuditService $audit,
        private readonly AssignmentNotificationService $notifications,
    ) {}

    public function update(ActivitySlot $slot, array $selection, User $actor): void
    {
        $this->lock->run($slot->activity_id, function () use ($slot, $selection, $actor) {
            $this->lock->refreshSlot($slot, $selection['expected_slot_state_token']);
            abort_if($slot->activity->isArchived(), 403);
            if (! $slot->assigned_character_id || $this->kind->isBench($slot)) {
                throw ValidationException::withMessages(['slot' => __('errors.only_filled_slots_can_be_dragged')]);
            }

            $values = $this->choices->reselectedFields($slot, $slot->assignedCharacter, $selection);
            $changed = false;
            foreach ($values as $key => $value) {
                $field = $slot->fieldValues->firstWhere('field_key', $key);
                if ($field->value != $value) {
                    $field->update(['value' => $value]);
                    $changed = true;
                }
            }
            if (! $changed) {
                return;
            }

            $assignment = $this->state->resolveActiveAssignment($slot);
            if (! $assignment) {
                $this->attendance->ensureActiveAssignments($slot->activity);
                $assignment = $this->state->resolveActiveAssignment($slot->load('assignments'));
            }
            $assignment->update(['field_values_snapshot' => $this->attendance->buildFieldValueSnapshot($slot)]);
            $application = $assignment->application;
            $this->audit->logRosterEvent($application ? 'updated' : 'manual_updated', $slot, $actor, [
                'selected_character_name' => $slot->assignedCharacter->name,
                'assignment_source' => $assignment->assignment_source,
                'field_assignment_updated' => true,
                'field_keys' => array_keys($values),
            ]);

            if ($slot->activity->status === Activity::STATUS_ASSIGNED) {
                if ($application) {
                    $this->notifications->notifyPlacementChanged($application, $slot, $actor);
                } else {
                    $this->notifications->notifyManualPlacementChanged($slot->activity, $slot->assignedCharacter, $slot, $actor);
                }
            }
        });
    }
}
