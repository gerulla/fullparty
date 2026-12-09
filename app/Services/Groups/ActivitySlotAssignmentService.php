<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\ActivitySlotFieldValue;
use App\Models\Character;
use App\Services\Notifications\AssignmentNotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivitySlotAssignmentService
{
    private const ANY_OPTION_KEY = 'any';

    public function __construct(
        private readonly ActivitySlotBench $slotBench,
        private readonly ActivitySlotKind $slotKind,
        private readonly ActivitySlotAttendanceService $attendanceService,
        private readonly ActivitySlotDesignationService $slotDesignationService,
        private readonly GroupActivityAuditService $activityAuditService,
        private readonly AssignmentNotificationService $assignmentNotificationService,
        private readonly BozjaHolsterPairService $bozjaHolsterPairService,
        private readonly ActivityRosterLock $rosterLock,
        private readonly ActivityRosterSummaryPresetBuilder $rosterPresets,
        private readonly ActivitySlotStateTokenService $stateTokens,
        private readonly ActivityFillInSlotService $fillInSlotService,
    ) {}

    /**
     * @param  array<string, mixed>  $fieldSelections
     * @param  array<string, array<string, mixed>>  $fieldDefinitions
     */
    public function assignFromApplication(
        ActivitySlot $targetSlot,
        ActivityApplication $application,
        array $fieldSelections,
        array $fieldDefinitions,
        ?int $assignedByUserId,
        ?ActivitySlot $sourceSlot = null,
        bool $ignoreApplicationChoices = false,
        ?string $filledGroupKey = null,
    ): void {
        $expectedTarget = $this->stateTokens->generate($targetSlot);
        $expectedSource = $sourceSlot ? $this->stateTokens->generate($sourceSlot) : null;

        $this->rosterLock->run((int) $targetSlot->activity_id, function () use (
            $targetSlot, $sourceSlot, $application, $fieldSelections, $fieldDefinitions,
            $assignedByUserId, $ignoreApplicationChoices, $expectedTarget, $expectedSource, $filledGroupKey,
        ): void {
            $this->rosterLock->refreshSlot($targetSlot, $expectedTarget);
            if ($sourceSlot) {
                abort_unless((int) $sourceSlot->activity_id === (int) $targetSlot->activity_id, 404);
                $this->rosterLock->refreshSlot($sourceSlot, $expectedSource);
            }
            $application->setRelations([]);
            $application->refresh();
            abort_unless((int) $application->activity_id === (int) $targetSlot->activity_id, 404);
            if (! in_array($application->status, ActivityApplication::ACTIVE_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'application_id' => __('groups.activities.management.messages.application_no_longer_pending_assignment'),
                ]);
            }
            $this->assignCurrentApplication($targetSlot, $application, $fieldSelections, $fieldDefinitions,
                $assignedByUserId, $sourceSlot, $ignoreApplicationChoices, $filledGroupKey);
        });
    }

    private function assignCurrentApplication(
        ActivitySlot $targetSlot,
        ActivityApplication $application,
        array $fieldSelections,
        array $fieldDefinitions,
        ?int $assignedByUserId,
        ?ActivitySlot $sourceSlot,
        bool $ignoreApplicationChoices,
        ?string $filledGroupKey,
    ): void {
        $targetSlot->loadMissing('fieldValues');

        if (! $application->selected_character_id) {
            throw ValidationException::withMessages([
                'application_id' => __('errors.application_character_required'),
            ]);
        }

        if (
            $sourceSlot
            && (int) $sourceSlot->assigned_character_id !== (int) $application->selected_character_id
            && (int) $sourceSlot->application_review_required_application_id !== (int) $application->id
        ) {
            throw ValidationException::withMessages([
                'source_slot_id' => __('errors.source_application_character_mismatch'),
            ]);
        }

        $conflictingSlot = $targetSlot->activity?->slots()
            ->where('assigned_character_id', $application->selected_character_id)
            ->when($sourceSlot, fn ($query) => $query->where('id', '!=', $sourceSlot->id))
            ->where('id', '!=', $targetSlot->id)
            ->first();

        if ($conflictingSlot) {
            throw ValidationException::withMessages([
                'application_id' => __('errors.this_character_is_already_assigned_to_another_slot_in_this_run'),
            ]);
        }

        $applicationAnswers = $application->answers->keyBy('question_key');
        $isTargetBench = $this->slotBench->isBench($targetSlot);
        $isSourceBench = $sourceSlot ? $this->slotBench->isBench($sourceSlot) : false;
        $targetPreviousCharacterId = $targetSlot->assigned_character_id;
        $targetPreviousCharacterName = $targetSlot->assignedCharacter?->name;
        $targetKeepsCurrentAssignee = $targetPreviousCharacterId !== null
            && (int) $targetPreviousCharacterId === (int) $application->selected_character_id;
        $targetHadDifferentOccupant = $targetPreviousCharacterId !== null
            && (int) $targetPreviousCharacterId !== (int) $application->selected_character_id;
        $displacedApplication = $this->findApplicationForAssignedCharacter($targetSlot);
        $originalTargetFieldValueSnapshot = $this->attendanceService->buildFieldValueSnapshot($targetSlot);
        $originalFilledGroupKey = $targetSlot->filled_group_key;

        DB::transaction(function () use (
            $targetSlot,
            $sourceSlot,
            $application,
            $fieldSelections,
            $fieldDefinitions,
            $assignedByUserId,
            $applicationAnswers,
            $isTargetBench,
            $isSourceBench,
            $targetKeepsCurrentAssignee,
            $targetHadDifferentOccupant,
            $displacedApplication,
            $ignoreApplicationChoices,
            $filledGroupKey,
        ) {
            $activity = $targetSlot->activity;
            if ($filledGroupKey !== null && $this->slotKind->isFillIn($targetSlot)) {
                $this->fillInSlotService->updateFilledGroup($activity, $targetSlot, $filledGroupKey);
            }
            $targetDesignationState = $this->designationState($targetSlot);
            $sourceDesignationState = $sourceSlot ? $this->designationState($sourceSlot) : $this->emptyDesignationState();

            if ($sourceSlot && ! $isSourceBench && $isTargetBench && $targetSlot->assigned_character_id) {
                throw ValidationException::withMessages([
                    'slot' => __('errors.promoting_a_bench_player_into_a_filled_roster_slot_must_use_the_reassignment_flow'),
                ]);
            }

            $targetSlot->update([
                'assigned_character_id' => $application->selected_character_id,
                'assigned_by_user_id' => $assignedByUserId,
                'application_review_required_application_id' => null,
                'application_review_required_at' => null,
            ]);
            $this->applyDesignationState(
                $targetSlot,
                $sourceSlot
                    ? $sourceDesignationState
                    : ($targetKeepsCurrentAssignee ? $targetDesignationState : $this->emptyDesignationState()),
            );

            if ($isTargetBench) {
                $this->clearSlotFieldValues($targetSlot);
            } elseif ($application->is_self_assignment) {
                // Direct entrants choose roster fields, without an approval questionnaire.
                $this->applyManualSlotFieldSelections(
                    $targetSlot, $fieldSelections, $fieldDefinitions, $application->selectedCharacter,
                );
            } else {
                $this->applySlotFieldSelections(
                    $targetSlot,
                    $fieldSelections,
                    $fieldDefinitions,
                    $applicationAnswers->all(),
                    $application->selectedCharacter,
                    $ignoreApplicationChoices,
                );
            }

            $application->update([
                'status' => $isTargetBench ? ActivityApplication::STATUS_ON_BENCH : ActivityApplication::STATUS_APPROVED,
                'reviewed_by_user_id' => $assignedByUserId,
                'reviewed_at' => now(),
                'review_reason' => null,
            ]);

            $this->attendanceService->moveOrCreateActiveAssignment(
                $targetSlot,
                (int) $application->selected_character_id,
                $application->id,
                $assignedByUserId,
                $this->attendanceService->buildFieldValueSnapshot($targetSlot),
            );

            if ($sourceSlot && (int) $sourceSlot->id !== (int) $targetSlot->id) {
                if ($isSourceBench && ! $isTargetBench && $displacedApplication && $targetHadDifferentOccupant) {
                    $sourceSlot->update([
                        'assigned_character_id' => $displacedApplication->selected_character_id,
                        'assigned_by_user_id' => $assignedByUserId,
                        'application_review_required_application_id' => null,
                        'application_review_required_at' => null,
                    ]);
                    $this->applyDesignationState($sourceSlot, $targetDesignationState);
                    $this->clearSlotFieldValues($sourceSlot);

                    $displacedApplication->update([
                        'status' => ActivityApplication::STATUS_ON_BENCH,
                        'reviewed_by_user_id' => $assignedByUserId,
                        'reviewed_at' => now(),
                        'review_reason' => null,
                    ]);

                    $this->attendanceService->moveOrCreateActiveAssignment(
                        $sourceSlot,
                        (int) $displacedApplication->selected_character_id,
                        $displacedApplication->id,
                        $assignedByUserId,
                        $this->attendanceService->buildFieldValueSnapshot($sourceSlot),
                    );
                } else {
                    $sourceSlot->update([
                        'assigned_character_id' => null,
                        'assigned_by_user_id' => null,
                        'application_review_required_application_id' => null,
                        'application_review_required_at' => null,
                    ]);
                    $this->applyDesignationState($sourceSlot, $this->emptyDesignationState());
                    $this->clearSlotFieldValues($sourceSlot);
                }
            } elseif ($displacedApplication && (int) $displacedApplication->id !== (int) $application->id) {
                $this->applyDesignationState($targetSlot, $this->emptyDesignationState());
                $displacedApplication->update([
                    'status' => ActivityApplication::STATUS_PENDING,
                    'reviewed_by_user_id' => null,
                    'reviewed_at' => null,
                    'review_reason' => null,
                ]);

                if ($activity && $displacedApplication->selected_character_id) {
                    $this->attendanceService->endActiveAssignment(
                        $activity,
                        (int) $displacedApplication->selected_character_id,
                    );
                }
            }
        });

        $event = match (true) {
            $sourceSlot !== null && $targetHadDifferentOccupant => 'replaced',
            $sourceSlot !== null => 'reassigned',
            $targetPreviousCharacterId !== null && (int) $targetPreviousCharacterId === (int) $application->selected_character_id => 'updated',
            $targetHadDifferentOccupant => 'replaced',
            default => 'assigned',
        };

        $metadata = [
            'application_status' => $application->fresh()?->status,
            'self_assignment' => $application->is_self_assignment,
            'selected_character_name' => $application->selectedCharacter?->name,
            'source_slot_label' => $sourceSlot ? ($sourceSlot->slot_label['en'] ?? $sourceSlot->slot_key) : null,
            'source_group_label' => $sourceSlot ? ($sourceSlot->group_label['en'] ?? $sourceSlot->group_key) : null,
            'displaced_character_name' => $targetPreviousCharacterName,
            'field_assignment_updated' => $event === 'updated',
            'application_choices_ignored' => $ignoreApplicationChoices,
        ];

        $this->activityAuditService->logRosterEvent(
            $event,
            $targetSlot->fresh(['activity.group', 'assignedCharacter']),
            $assignedByUserId,
            $metadata,
        );

        $slotsNeedingCleanup = array_filter([
            $targetSlot,
            $sourceSlot,
        ]);

        if ($slotsNeedingCleanup !== []) {
            $this->slotDesignationService->clearInvalidDesignations($slotsNeedingCleanup, $assignedByUserId);
        }

        $updatedTargetSlot = $targetSlot->fresh(['fieldValues']);
        $targetFieldValuesChanged = $updatedTargetSlot
            ? $this->attendanceService->buildFieldValueSnapshot($updatedTargetSlot) !== $originalTargetFieldValueSnapshot
            : false;

        if (
            $targetSlot->activity?->status !== Activity::STATUS_ASSIGNED
            || ($event === 'updated' && ! $targetFieldValuesChanged && $originalFilledGroupKey === $updatedTargetSlot?->filled_group_key)
        ) {
            return;
        }

        $updatedApplication = $application->fresh(['activity.group', 'user', 'selectedCharacter']);

        if ($updatedApplication && $updatedTargetSlot) {
            $this->assignmentNotificationService->notifyPlacementChanged(
                $updatedApplication,
                $updatedTargetSlot,
                $assignedByUserId,
            );
        }

        if ($displacedApplication && (int) $displacedApplication->id !== (int) $application->id) {
            $updatedDisplacedApplication = $displacedApplication->fresh(['activity.group', 'user', 'selectedCharacter']);
            $displacedSlot = $updatedDisplacedApplication?->status === ActivityApplication::STATUS_ON_BENCH && $sourceSlot
                ? $sourceSlot->fresh()
                : null;

            if ($updatedDisplacedApplication) {
                $this->assignmentNotificationService->notifyPlacementChanged(
                    $updatedDisplacedApplication,
                    $displacedSlot,
                    $assignedByUserId,
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $fieldSelections
     * @param  array<string, array<string, mixed>>  $fieldDefinitions
     */
    public function assignManualCharacter(
        ActivitySlot $targetSlot,
        Character $character,
        array $fieldSelections,
        array $fieldDefinitions,
        int $assignedByUserId,
        ?ActivitySlot $sourceSlot = null,
        ?string $filledGroupKey = null,
        bool $selfAssignment = false,
    ): void {
        $expectedTarget = $this->stateTokens->generate($targetSlot);
        $expectedSource = $sourceSlot ? $this->stateTokens->generate($sourceSlot) : null;

        $this->rosterLock->run((int) $targetSlot->activity_id, function () use (
            $targetSlot, $sourceSlot, $character, $fieldSelections, $fieldDefinitions,
            $assignedByUserId, $expectedTarget, $expectedSource, $filledGroupKey, $selfAssignment,
        ): void {
            $this->rosterLock->refreshSlot($targetSlot, $expectedTarget);
            if ($selfAssignment) {
                $character = Character::where('user_id', $assignedByUserId)->lockForUpdate()->findOrFail($character->id);
                if ($targetSlot->activity->isArchived()) {
                    throw ValidationException::withMessages(['activity' => __('errors.archived_activities_cannot_accept_self_assigned_roster_changes')]);
                }
                if ($targetSlot->activity->slots()->whereHas('assignedCharacter', fn ($query) => $query->where('user_id', $assignedByUserId))->exists()) {
                    throw ValidationException::withMessages(['slot' => __('errors.you_are_already_assigned_to_this_run')]);
                }
            }
            if ($sourceSlot) {
                abort_unless((int) $sourceSlot->activity_id === (int) $targetSlot->activity_id, 404);
                $this->rosterLock->refreshSlot($sourceSlot, $expectedSource);
            }
            $this->assignCurrentManualCharacter($targetSlot, $character, $fieldSelections,
                $fieldDefinitions, $assignedByUserId, $sourceSlot, $filledGroupKey);
        });
    }

    private function assignCurrentManualCharacter(
        ActivitySlot $targetSlot,
        Character $character,
        array $fieldSelections,
        array $fieldDefinitions,
        int $assignedByUserId,
        ?ActivitySlot $sourceSlot,
        ?string $filledGroupKey,
    ): void {
        $targetSlot->loadMissing('fieldValues');
        $character->loadMissing(['user', 'classes', 'phantomJobs']);

        $activity = $targetSlot->activity;

        if (! $activity) {
            throw ValidationException::withMessages([
                'slot' => __('errors.slot_activity_missing'),
            ]);
        }

        if ($sourceSlot && (int) $sourceSlot->assigned_character_id !== (int) $character->id) {
            throw ValidationException::withMessages([
                'source_slot_id' => __('errors.source_character_mismatch'),
            ]);
        }

        if (
            $targetSlot->assigned_character_id !== null
            && (int) $targetSlot->assigned_character_id !== (int) $character->id
        ) {
            throw ValidationException::withMessages([
                'slot' => __('errors.manual_assignment_is_only_available_for_empty_slots_or_the_currently_assigned_manual_character'),
            ]);
        }

        $conflictingSlot = $activity->slots()
            ->where('assigned_character_id', $character->id)
            ->when($sourceSlot, fn ($query) => $query->where('id', '!=', $sourceSlot->id))
            ->where('id', '!=', $targetSlot->id)
            ->first();

        if ($conflictingSlot) {
            throw ValidationException::withMessages([
                'character_id' => __('errors.this_character_is_already_assigned_to_another_slot_in_this_run'),
            ]);
        }

        $activeApplicationExists = $activity->applications()
            ->where('selected_character_id', $character->id)
            ->whereIn('status', ActivityApplication::ACTIVE_STATUSES)
            ->exists();

        if ($activeApplicationExists) {
            throw ValidationException::withMessages([
                'character_id' => __('errors.this_character_already_has_an_active_application_for_this_run'),
            ]);
        }

        $missingAssignmentExists = ActivitySlotAssignment::query()
            ->where('activity_id', $activity->id)
            ->where('character_id', $character->id)
            ->where('attendance_status', ActivitySlotAssignment::STATUS_MISSING)
            ->exists();

        if ($missingAssignmentExists) {
            throw ValidationException::withMessages([
                'character_id' => __('errors.this_character_is_currently_marked_missing_for_this_run_and_must_be_restored_before_being_assigned_again'),
            ]);
        }

        $targetPreviousCharacterId = $targetSlot->assigned_character_id;
        $originalTargetFieldValueSnapshot = $this->attendanceService->buildFieldValueSnapshot($targetSlot);
        $originalFilledGroupKey = $targetSlot->filled_group_key;
        $isTargetBench = $this->slotBench->isBench($targetSlot);

        DB::transaction(function () use (
            $targetSlot,
            $sourceSlot,
            $character,
            $fieldSelections,
            $fieldDefinitions,
            $assignedByUserId,
            $isTargetBench,
            $activity,
            $targetPreviousCharacterId,
            $filledGroupKey,
        ) {
            if ($filledGroupKey !== null && $this->slotKind->isFillIn($targetSlot)) {
                $this->fillInSlotService->updateFilledGroup($activity, $targetSlot, $filledGroupKey);
            }
            $targetDesignationState = $this->designationState($targetSlot);
            $sourceDesignationState = $sourceSlot ? $this->designationState($sourceSlot) : $this->emptyDesignationState();

            $designationState = $sourceSlot ? $sourceDesignationState : $this->emptyDesignationState();
            if (! $sourceSlot && $targetPreviousCharacterId !== null
                && (int) $targetPreviousCharacterId === (int) $character->id) {
                $designationState = $targetDesignationState;
            }

            $targetSlot->update([
                'assigned_character_id' => $character->id,
                'assigned_by_user_id' => $assignedByUserId,
                'application_review_required_application_id' => null,
                'application_review_required_at' => null,
            ]);
            $this->applyDesignationState($targetSlot, $designationState);

            if ($isTargetBench) {
                $this->clearSlotFieldValues($targetSlot);
            } else {
                $this->applyManualSlotFieldSelections($targetSlot, $fieldSelections, $fieldDefinitions, $character);
            }

            $this->attendanceService->moveOrCreateActiveAssignment(
                $targetSlot,
                (int) $character->id,
                null,
                $assignedByUserId,
                $this->attendanceService->buildFieldValueSnapshot($targetSlot),
            );

            if ($sourceSlot && (int) $sourceSlot->id !== (int) $targetSlot->id) {
                $sourceSlot->update([
                    'assigned_character_id' => null,
                    'assigned_by_user_id' => null,
                    'application_review_required_application_id' => null,
                    'application_review_required_at' => null,
                ]);
                $this->applyDesignationState($sourceSlot, $this->emptyDesignationState());
                $this->clearSlotFieldValues($sourceSlot);

                $sourceAssignment = ActivitySlotAssignment::query()
                    ->where('activity_id', $activity->id)
                    ->where('character_id', $character->id)
                    ->whereNull('ended_at')
                    ->latest('assigned_at')
                    ->first();

                if ($sourceAssignment) {
                    $sourceAssignment->update([
                        'assignment_source' => ActivitySlotAssignment::SOURCE_MANUAL,
                    ]);
                }
            }
        });

        $updatedTargetSlot = $targetSlot->fresh(['fieldValues']);
        $targetFieldValuesChanged = $updatedTargetSlot
            ? $this->attendanceService->buildFieldValueSnapshot($updatedTargetSlot) !== $originalTargetFieldValueSnapshot
            : false;
        $event = $targetPreviousCharacterId === null ? 'manual_assigned' : 'manual_updated';

        $this->activityAuditService->logRosterEvent(
            $event,
            $targetSlot->fresh(['activity.group', 'assignedCharacter']),
            $assignedByUserId,
            [
                'selected_character_name' => $character->name,
                'assignment_source' => ActivitySlotAssignment::SOURCE_MANUAL,
                'source_slot_label' => $sourceSlot ? ($sourceSlot->slot_label['en'] ?? $sourceSlot->slot_key) : null,
                'source_group_label' => $sourceSlot ? ($sourceSlot->group_label['en'] ?? $sourceSlot->group_key) : null,
                'field_assignment_updated' => $targetPreviousCharacterId === $character->id,
            ],
        );

        $slotsNeedingCleanup = array_filter([
            $targetSlot,
            $sourceSlot,
        ]);

        if ($slotsNeedingCleanup !== []) {
            $this->slotDesignationService->clearInvalidDesignations($slotsNeedingCleanup, $assignedByUserId);
        }

        if (
            $targetSlot->activity?->status !== Activity::STATUS_ASSIGNED
            || ($targetPreviousCharacterId === $character->id && ! $targetFieldValuesChanged && $originalFilledGroupKey === $updatedTargetSlot?->filled_group_key)
        ) {
            return;
        }

        if ($updatedTargetSlot) {
            $this->assignmentNotificationService->notifyManualPlacementChanged(
                $activity,
                $character->fresh('user') ?? $character,
                $updatedTargetSlot,
                $assignedByUserId,
            );
        }
    }

    private function findApplicationForAssignedCharacter(ActivitySlot $slot): ?ActivityApplication
    {
        if (! $slot->assigned_character_id) {
            return null;
        }

        return $slot->activity
            ?->applications()
            ->where('selected_character_id', $slot->assigned_character_id)
            ->whereIn('status', [
                ActivityApplication::STATUS_APPROVED,
                ActivityApplication::STATUS_ON_BENCH,
            ])
            ->latest('reviewed_at')
            ->first();
    }

    private function clearSlotFieldValues(ActivitySlot $slot): void
    {
        foreach ($slot->fieldValues as $fieldValue) {
            $fieldValue->clearSelection();
        }
    }

    /**
     * @param  array<string, mixed>  $fieldSelections
     * @param  array<string, array<string, mixed>>  $fieldDefinitions
     */
    private function applyManualSlotFieldSelections(
        ActivitySlot $slot,
        array $fieldSelections,
        array $fieldDefinitions,
        Character $character,
    ): void {
        foreach ($slot->fieldValues as $fieldValue) {
            $definition = $fieldDefinitions[$fieldValue->field_key] ?? null;

            if (! $definition) {
                $fieldValue->clearSelection();

                continue;
            }

            $selectedValue = $fieldSelections[$fieldValue->field_key] ?? null;

            if ($selectedValue === null || $selectedValue === '' || $selectedValue === []) {
                throw ValidationException::withMessages([
                    "field_values.{$fieldValue->field_key}" => __('errors.please_choose_a_value_for_every_slot_field'),
                ]);
            }

            if ($this->isHolsterPairField($definition)) {
                $fieldValue->update([
                    'value' => $this->resolveHolsterPairStoredValue(
                        $definition,
                        $selectedValue,
                        "field_values.{$fieldValue->field_key}",
                    ),
                ]);

                continue;
            }

            $normalizedSelection = $this->normalizeSelection($selectedValue);

            if (count($normalizedSelection) === 0) {
                throw ValidationException::withMessages([
                    "field_values.{$fieldValue->field_key}" => __('errors.please_choose_a_value_for_every_slot_field'),
                ]);
            }

            $allowedOptionKeys = collect($definition['options'] ?? [])
                ->map(fn (array $option) => (string) ($option['key'] ?? ''))
                ->filter()
                ->values()
                ->all();

            foreach ($normalizedSelection as $selection) {
                if (! in_array($selection, $allowedOptionKeys, true)) {
                    throw ValidationException::withMessages([
                        "field_values.{$fieldValue->field_key}" => __('errors.selected_slot_values_must_be_valid_options_for_this_field'),
                    ]);
                }
            }

            $this->saveFieldSelection($slot, $fieldValue, $definition, $selectedValue, $normalizedSelection);
        }
    }

    /**
     * @param  array<string, mixed>  $fieldSelections
     * @param  array<string, array<string, mixed>>  $fieldDefinitions
     * @param  array<string, mixed>  $applicationAnswers
     */
    private function applySlotFieldSelections(
        ActivitySlot $slot,
        array $fieldSelections,
        array $fieldDefinitions,
        array $applicationAnswers,
        ?Character $character,
        bool $ignoreApplicationChoices,
    ): void {
        foreach ($slot->fieldValues as $fieldValue) {
            $definition = $fieldDefinitions[$fieldValue->field_key] ?? null;

            if (! $definition) {
                $fieldValue->clearSelection();

                continue;
            }

            $selectedValue = $fieldSelections[$fieldValue->field_key] ?? null;

            if ($selectedValue === null || $selectedValue === '' || $selectedValue === []) {
                throw ValidationException::withMessages([
                    "field_values.{$fieldValue->field_key}" => __('errors.please_choose_a_value_for_every_slot_field'),
                ]);
            }

            $applicationKey = (string) ($definition['application_key'] ?? '');
            $applicationAnswer = $applicationKey !== '' ? ($applicationAnswers[$applicationKey] ?? null) : null;

            if ($this->isHolsterPairField($definition)) {
                $pair = $this->resolveHolsterPairStoredValue(
                    $definition,
                    $selectedValue,
                    "field_values.{$fieldValue->field_key}",
                );
                $choicesIgnoredForField = $ignoreApplicationChoices && $this->canIgnoreApplicationChoicesForField($definition);

                if (! $choicesIgnoredForField && ! BozjaHolsterPairService::isAnySelection($applicationAnswer?->value)
                    && ! $this->submittedHolsterPairKeys($applicationAnswer?->value)
                        ->contains($this->bozjaHolsterPairService->pairKey($pair))) {
                    throw ValidationException::withMessages([
                        "field_values.{$fieldValue->field_key}" => __('errors.selected_holster_pairs_must_come_from_the_application'),
                    ]);
                }

                $fieldValue->update(['value' => $pair]);

                continue;
            }

            $choicesIgnoredForField = $ignoreApplicationChoices && $this->canIgnoreApplicationChoicesForField($definition);
            $allowedOptionKeys = $choicesIgnoredForField
                ? $this->allowedOptionKeysWhenIgnoringApplicationChoices($definition, $applicationAnswer?->value, $character)
                : $this->allowedOptionKeysForApplicationAnswer($definition, $applicationAnswer?->value);
            $normalizedSelection = $this->normalizeSelection($selectedValue);

            if (count($normalizedSelection) === 0) {
                throw ValidationException::withMessages([
                    "field_values.{$fieldValue->field_key}" => __('errors.please_choose_a_value_for_every_slot_field'),
                ]);
            }

            foreach ($normalizedSelection as $selection) {
                if (! in_array($selection, $allowedOptionKeys, true)) {
                    throw ValidationException::withMessages([
                        "field_values.{$fieldValue->field_key}" => $choicesIgnoredForField
                            ? $this->ignoredApplicationChoicesValidationMessage($definition)
                            : __('errors.selected_slot_values_must_come_from_the_application'),
                    ]);
                }
            }

            $this->saveFieldSelection($slot, $fieldValue, $definition, $selectedValue, $normalizedSelection);
        }
    }

    private function saveFieldSelection(
        ActivitySlot $slot,
        ActivitySlotFieldValue $field,
        array $definition,
        mixed $input,
        array $keys,
    ): void {
        if (is_array($input) && array_key_exists('tentative_phantom_jobs', $input)) {
            $candidates = $input['tentative_phantom_jobs'];
            if (empty($definition['allows_tentative_jobs']) || $field->source !== 'phantom_jobs' || $field->field_type !== 'single_select'
                || count($input) !== 1 || ! is_array($candidates) || ! array_is_list($candidates)
                || array_diff($keys, $this->definedOptionKeys($definition))
                || count($candidates) > 3 || count($candidates) !== count(array_unique($keys))
                || ! in_array($slot->activity->status, [Activity::STATUS_DRAFT, Activity::STATUS_SCHEDULED], true)
                || ! $this->rosterPresets->usesGroupPhantomCompositions($slot->activity)) {
                throw ValidationException::withMessages([
                    "field_values.{$field->field_key}" => __('errors.invalid_tentative_phantom_jobs'),
                ]);
            }

            $options = collect($definition['options'])->keyBy('key');
            $jobs = array_map(function (string $key) use ($definition, $options) {
                $option = $options->get($key);
                $meta = $option['meta'] ?? [];

                return $this->resolveSingleStoredValue($definition, $option, $key) + [
                    'icon_url' => ($meta['transparent_icon_url'] ?? null) ?: ($meta['icon_url'] ?? $meta['sprite_url'] ?? null),
                ];
            }, $keys);

            $field->update(['value' => null, 'tentative_phantom_jobs' => $jobs]);

            return;
        }

        if ($field->source === 'phantom_jobs' && $field->field_type === 'single_select' && count($keys) > 1) {
            throw ValidationException::withMessages([
                "field_values.{$field->field_key}" => __('errors.selected_slot_values_must_be_valid_options_for_this_field'),
            ]);
        }

        $field->update([
            'value' => $this->resolveStoredValue($definition, count($keys) > 1 ? $keys : $keys[0]),
            'tentative_phantom_jobs' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function canIgnoreApplicationChoicesForField(array $definition): bool
    {
        return in_array($definition['source'] ?? null, ['character_classes', 'phantom_jobs', 'raid_positions'], true)
            || $this->isHolsterPairField($definition)
            || $this->isStaticRaidPositionField($definition);
    }

    private function submittedHolsterPairKeys(mixed $value): Collection
    {
        return collect($this->bozjaHolsterPairService->normalizePairs($value))
            ->map(fn (array $submittedPair) => $this->bozjaHolsterPairService->pairKey($submittedPair));
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function isHolsterPairField(array $definition): bool
    {
        return ($definition['source'] ?? null) === 'bozja_holsters'
            && ($definition['type'] ?? null) === 'holster_pair';
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{prepop_id: int, refill_id: int|null, prepop_label: mixed, refill_label: mixed}
     */
    private function resolveHolsterPairStoredValue(array $definition, mixed $selection, string $attribute): array
    {
        $pair = $this->bozjaHolsterPairService->normalizePair($selection);

        if ($pair === null) {
            throw ValidationException::withMessages([
                $attribute => __('holsters.invalid_selection'),
            ]);
        }

        $options = collect($definition['options'] ?? [])->keyBy(
            fn (array $option) => (string) ($option['key'] ?? ''),
        );
        $prepop = $options->get((string) $pair['prepop_id']);
        $refill = $options->get((string) $pair['refill_id']);

        if (! $this->bozjaHolsterPairService->pairIsAvailableInOptions($pair, $definition['options'] ?? [])) {
            throw ValidationException::withMessages([
                $attribute => __('holsters.invalid_selection'),
            ]);
        }

        return [
            ...$pair,
            'prepop_label' => $prepop['label'] ?? null,
            'refill_label' => $refill['label'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function ignoredApplicationChoicesValidationMessage(array $definition): string
    {
        if ($this->isRaidPositionField($definition)) {
            return __('errors.selected_raid_position_values_must_be_valid_options_for_this_field');
        }

        return __('errors.selected_class_and_phantom_job_values_must_be_available_to_the_character');
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<int, string>
     */
    private function allowedOptionKeysWhenIgnoringApplicationChoices(
        array $definition,
        mixed $applicationAnswer,
        ?Character $character,
    ): array {
        if ($this->isRaidPositionField($definition)) {
            return $this->definedOptionKeys($definition);
        }

        if (! $character) {
            return [];
        }

        if (in_array($definition['source'] ?? null, ['character_classes', 'phantom_jobs'], true)
            && ! $character->hasJobProgressData($definition['source'])) {
            return $this->definedOptionKeys($definition);
        }

        $availableOptionKeys = match ($definition['source'] ?? null) {
            'character_classes' => $character->classes
                ->filter(fn ($characterClass) => (int) ($characterClass->pivot?->level ?? 0) > 0)
                ->pluck('id'),
            'phantom_jobs' => $character->phantomJobs
                ->filter(fn ($phantomJob) => (int) ($phantomJob->pivot?->current_level ?? 0) > 0)
                ->pluck('id'),
            default => null,
        };

        if ($availableOptionKeys === null) {
            return $this->allowedOptionKeysForApplicationAnswer($definition, $applicationAnswer);
        }

        $definedOptionKeys = $this->definedOptionKeys($definition);

        return $availableOptionKeys
            ->map(fn ($id) => (string) $id)
            ->filter(fn (string $id) => in_array($id, $definedOptionKeys, true))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function isRaidPositionField(array $definition): bool
    {
        return ($definition['source'] ?? null) === 'raid_positions'
            || $this->isStaticRaidPositionField($definition);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function isStaticRaidPositionField(array $definition): bool
    {
        if (($definition['source'] ?? null) !== 'static_options') {
            return false;
        }

        $key = strtolower((string) ($definition['key'] ?? ''));
        $applicationKey = strtolower((string) ($definition['application_key'] ?? ''));

        return str_contains($key, 'position') || str_contains($applicationKey, 'position');
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<int, string>
     */
    private function definedOptionKeys(array $definition): array
    {
        return collect($definition['options'] ?? [])
            ->map(fn (array $option) => (string) ($option['key'] ?? $option['value'] ?? ''))
            ->filter(fn (string $key) => $key !== '' && $key !== self::ANY_OPTION_KEY)
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<int, string>
     */
    private function allowedOptionKeysForApplicationAnswer(array $definition, mixed $value): array
    {
        $answerOptionKeys = $this->normalizeAnswerValues($value);

        if (! in_array(self::ANY_OPTION_KEY, $answerOptionKeys, true)) {
            return $answerOptionKeys;
        }

        return collect($definition['options'] ?? [])
            ->map(fn (array $option) => (string) ($option['key'] ?? $option['value'] ?? ''))
            ->filter(fn (string $key) => $key !== '' && $key !== self::ANY_OPTION_KEY)
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function normalizeAnswerValues(mixed $value): array
    {
        if (is_array($value)) {
            return collect($value)
                ->map(fn ($entry) => is_scalar($entry) ? (string) $entry : null)
                ->filter(fn (?string $entry) => filled($entry))
                ->values()
                ->all();
        }

        if (! filled($value)) {
            return [];
        }

        return [(string) $value];
    }

    /**
     * @return array<int, string>
     */
    private function normalizeSelection(mixed $value): array
    {
        if (is_array($value) && array_key_exists('tentative_phantom_jobs', $value)) {
            $value = $value['tentative_phantom_jobs'];
            if (! is_array($value)) {
                return [];
            }
        }

        if (is_array($value)) {
            return collect($value)
                ->map(fn ($entry) => is_scalar($entry) ? (string) $entry : null)
                ->filter(fn (?string $entry) => filled($entry))
                ->values()
                ->all();
        }

        if (! filled($value)) {
            return [];
        }

        return [(string) $value];
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function resolveStoredValue(array $definition, string|array $selection): ?array
    {
        $optionMap = collect($definition['options'] ?? [])
            ->keyBy(fn (array $option) => (string) ($option['key'] ?? ''));

        if (is_array($selection)) {
            return collect($selection)
                ->map(fn (string $value) => $this->resolveSingleStoredValue($definition, $optionMap->get($value), $value))
                ->filter()
                ->values()
                ->all();
        }

        return $this->resolveSingleStoredValue($definition, $optionMap->get($selection), $selection);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>|null  $option
     * @return array<string, mixed>|null
     */
    private function resolveSingleStoredValue(array $definition, ?array $option, string $selection): ?array
    {
        if (! $option) {
            return null;
        }

        $source = $definition['source'] ?? null;
        $label = $option['label'] ?? null;
        $meta = is_array($option['meta'] ?? null) ? $option['meta'] : [];

        return match ($source) {
            'character_classes' => [
                'id' => (int) $selection,
                'name' => is_array($label) ? ($label['en'] ?? reset($label) ?: '') : (string) $label,
                'role' => $meta['role'] ?? null,
                'shorthand' => $meta['shorthand'] ?? null,
            ],
            'phantom_jobs' => [
                'id' => (int) $selection,
                'name' => is_array($label) ? ($label['en'] ?? reset($label) ?: '') : (string) $label,
            ],
            'raid_positions' => [
                'key' => $selection,
                'label' => $label,
            ],
            'static_options' => [
                'key' => $selection,
                'label' => $label,
            ],
            default => [
                'key' => $selection,
                'label' => $label,
            ],
        };
    }

    /**
     * @return array<string, bool>
     */
    private function designationState(ActivitySlot $slot): array
    {
        return $slot->designationState();
    }

    /**
     * @return array<string, bool>
     */
    private function emptyDesignationState(): array
    {
        return ActivitySlot::emptyDesignationState();
    }

    /**
     * @param  array<string, bool>  $designationState
     */
    private function applyDesignationState(ActivitySlot $slot, array $designationState): void
    {
        $slot->update($this->slotKind->designationsForAssignee($slot, $designationState));
    }
}
