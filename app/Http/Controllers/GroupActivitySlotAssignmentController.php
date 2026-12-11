<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\Character;
use App\Models\Group;
use App\Services\Groups\ActivityApplicationReviewSlotStateService;
use App\Services\Groups\ActivityFillInSlotService;
use App\Services\Groups\ActivityManagementRealtimeService;
use App\Services\Groups\ActivitySlotAssignmentService;
use App\Services\Groups\ActivitySlotFieldDefinitionBuilder;
use App\Services\Groups\ActivitySlotSerializer;
use App\Services\Groups\ActivitySlotStateTokenService;
use App\Services\Groups\ApplicantQueue\ApplicantQueuePayloadBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GroupActivitySlotAssignmentController extends Controller
{
    public function store(
        Request $request,
        Group $group,
        Activity $activity,
        ActivitySlot $slot,
        ActivitySlotFieldDefinitionBuilder $fieldDefinitionBuilder,
        ActivitySlotAssignmentService $slotAssignmentService,
        ActivityApplicationReviewSlotStateService $applicationReviewSlotStateService,
        ActivityFillInSlotService $fillInSlotService,
        ActivitySlotSerializer $slotSerializer,
        ActivitySlotStateTokenService $slotStateTokenService,
        ApplicantQueuePayloadBuilder $queuePayloadBuilder,
        ActivityManagementRealtimeService $activityManagementRealtimeService,
    ): JsonResponse {
        $this->authorize('manageDashboard', [$activity, $group]);

        if ($activity->isArchived()) {
            abort(403);
        }

        if ((int) $slot->activity_id !== (int) $activity->id) {
            abort(404);
        }

        $validated = $request->validate([
            'application_id' => ['sometimes', 'nullable', 'integer', 'required_without:character_id'],
            'character_id' => ['sometimes', 'nullable', 'integer', 'required_without:application_id'],
            'ignore_application_choices' => ['sometimes', 'boolean'],
            'filled_group_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'field_values' => ['sometimes', 'array'],
            'source_slot_id' => ['sometimes', 'nullable', 'integer'],
            'expected_slot_state_token' => ['required', 'string'],
            'expected_source_slot_state_token' => ['sometimes', 'nullable', 'string'],
        ]);

        $sourceSlot = null;

        if (! empty($validated['source_slot_id'])) {
            $sourceSlot = $activity->slots()
                ->with(['assignedCharacter', 'fieldValues', 'activity', 'assignments'])
                ->find((int) $validated['source_slot_id']);

            if (! $sourceSlot) {
                abort(404);
            }
        }

        $fieldDefinitions = collect($fieldDefinitionBuilder->build($activity->activityTypeVersion, $group->id))
            ->map(fn (array $definition) => $definition + ['allows_tentative_jobs' => true])
            ->keyBy(fn (array $definition) => (string) $definition['key'])
            ->all();

        $slot->load(['assignedCharacter', 'fieldValues', 'activity', 'assignments']);
        $slotStateTokenService->assertMatches($slot, $validated['expected_slot_state_token']);

        if ($sourceSlot) {
            $slotStateTokenService->assertMatches($sourceSlot, $validated['expected_source_slot_state_token'] ?? null);
        }

        if ($slot->slot_kind === ActivitySlot::SLOT_KIND_FILL_IN && blank($validated['filled_group_key'] ?? null)) {
            throw ValidationException::withMessages([
                'filled_group_key' => __('errors.choose_the_party_this_fill_in_covered'),
            ]);
        }

        if ($slot->slot_kind === ActivitySlot::SLOT_KIND_FILL_IN) {
            $fillInSlotService->assertFilledGroupExists($activity, (string) $validated['filled_group_key']);
        }

        $targetPreviousCharacterId = $slot->assigned_character_id;
        $removedQueueApplicationIds = [];
        $removedSlotIds = [];
        $restoredQueueApplication = null;
        $queueApplicationSyncIds = [];
        $applicationReviewCleanup = [
            'updated_slots' => [],
            'removed_slot_ids' => [],
        ];

        if (! empty($validated['character_id'])) {
            $groupMemberUserIds = $group->memberships()
                ->pluck('user_id')
                ->push($group->owner_id)
                ->filter()
                ->unique()
                ->values();

            /** @var Character|null $character */
            $character = Character::query()
                ->with(['user', 'classes', 'phantomJobs'])
                ->whereNotNull('verified_at')
                ->whereIn('user_id', $groupMemberUserIds)
                ->find((int) $validated['character_id']);

            if (! $character) {
                abort(404);
            }

            $slotAssignmentService->assignManualCharacter(
                $slot,
                $character,
                $validated['field_values'] ?? [],
                $fieldDefinitions,
                (int) $request->user()->id,
                $sourceSlot,
                filledGroupKey: $validated['filled_group_key'] ?? null,
            );
        } else {
            /** @var ActivityApplication|null $application */
            $application = $activity->applications()
                ->with(['answers', 'selectedCharacter.classes', 'selectedCharacter.phantomJobs'])
                ->find((int) $validated['application_id']);

            if (! $application) {
                abort(404);
            }

            if (! $this->applicationCanBeAssigned($application, $slot, $sourceSlot)) {
                return $this->applicationUnavailableResponse(
                    $activity,
                    $application,
                );
            }

            $applicationFieldDefinitions = collect($fieldDefinitions)
                ->filter(fn (array $definition) => filled($definition['application_key'] ?? null))
                ->all();
            $wasPendingQueueApplication = $sourceSlot === null
                && $application->status === ActivityApplication::STATUS_PENDING;

            $slotAssignmentService->assignFromApplication(
                $slot,
                $application,
                $validated['field_values'] ?? [],
                $applicationFieldDefinitions,
                (int) $request->user()->id,
                $sourceSlot,
                (bool) ($validated['ignore_application_choices'] ?? false),
                filledGroupKey: $validated['filled_group_key'] ?? null,
            );

            if ($wasPendingQueueApplication) {
                $removedQueueApplicationIds[] = (int) $application->id;
            }

            $applicationReviewCleanup = $applicationReviewSlotStateService->releaseFlaggedAssignmentsForApplication(
                $activity,
                $application,
                $request->user(),
                array_values(array_filter([
                    (int) $slot->id,
                    $sourceSlot ? (int) $sourceSlot->id : null,
                ])),
            );
        }

        if ($applicationReviewCleanup['removed_slot_ids'] !== []) {
            $removedSlotIds = [
                ...$removedSlotIds,
                ...$applicationReviewCleanup['removed_slot_ids'],
            ];
        }

        if (
            $sourceSlot
            && (int) $sourceSlot->id !== (int) $slot->id
            && $sourceSlot->slot_kind === ActivitySlot::SLOT_KIND_FILL_IN
        ) {
            $sourceSlot->refresh();

            if ($sourceSlot->assigned_character_id === null) {
                $removedSlotIds[] = (int) $sourceSlot->id;
                $fillInSlotService->delete($activity, $sourceSlot);
                $sourceSlot = null;
            }
        }

        $slot->load(['assignedCharacter', 'fieldValues', 'assignments']);
        $updatedSlots = [$slotSerializer->serialize($slot, forEditor: true)];

        if ($sourceSlot) {
            $sourceSlot->load(['assignedCharacter', 'fieldValues', 'assignments']);
            $updatedSlots[] = $slotSerializer->serialize($sourceSlot, forEditor: true);
        }

        if ($applicationReviewCleanup['updated_slots'] !== []) {
            $updatedSlots = [
                ...$updatedSlots,
                ...$applicationReviewCleanup['updated_slots'],
            ];
        }

        if (
            empty($validated['character_id'])
            && $sourceSlot === null
            && $targetPreviousCharacterId !== null
            && (int) $targetPreviousCharacterId !== (int) $slot->assigned_character_id
        ) {
            $displacedApplication = $activity->applications()
                ->with(['answers', 'selectedCharacter.occultProgress', 'selectedCharacter.phantomJobs', 'user'])
                ->where('selected_character_id', $targetPreviousCharacterId)
                ->where('status', ActivityApplication::STATUS_PENDING)
                ->latest('submitted_at')
                ->first();

            if ($displacedApplication) {
                $displacedApplication->loadMissing(['selectedCharacter.classes']);
                $restoredQueueApplication = $queuePayloadBuilder->serializeApplicationForModerator(
                    $displacedApplication,
                    $activity->activityTypeVersion,
                    $activity->group,
                    (int) $request->user()->id,
                );
                $queueApplicationSyncIds[] = (int) $displacedApplication->id;
            }
        }

        $pendingApplicationCount = $activity->applications()
            ->where('status', ActivityApplication::STATUS_PENDING)
            ->count();

        $activityManagementRealtimeService->broadcastPatch($activity, [
            'updated_slots' => $updatedSlots,
            'removed_slot_ids' => array_values(array_unique($removedSlotIds)),
            'pending_application_count' => $pendingApplicationCount,
            'queue_application_sync_ids' => array_values(array_unique($queueApplicationSyncIds)),
            'queue_application_remove_ids' => array_values(array_unique($removedQueueApplicationIds)),
        ]);

        return response()->json([
            'slot' => $slotSerializer->serialize($slot, forEditor: true),
            'slots' => $updatedSlots,
            'removed_slot_ids' => array_values(array_unique($removedSlotIds)),
            'pending_application_count' => $pendingApplicationCount,
            'queue_application_remove_ids' => array_values(array_unique($removedQueueApplicationIds)),
            'restored_queue_application' => $restoredQueueApplication,
        ]);
    }

    private function applicationCanBeAssigned(
        ActivityApplication $application,
        ActivitySlot $slot,
        ?ActivitySlot $sourceSlot,
    ): bool {
        $isFlaggedAssignmentReview = in_array($application->status, [
            ActivityApplication::STATUS_ASSIGNED,
            ActivityApplication::STATUS_ON_BENCH,
        ], true) && (
            (int) $slot->application_review_required_application_id === (int) $application->id
            || ($sourceSlot !== null
                && (int) $sourceSlot->application_review_required_application_id === (int) $application->id)
        );

        return $application->status === ActivityApplication::STATUS_PENDING
            || $isFlaggedAssignmentReview
            || (
                $application->status === ActivityApplication::STATUS_ASSIGNED
                && (int) $application->selected_character_id === (int) $slot->assigned_character_id
            )
            || (
                $application->status === ActivityApplication::STATUS_ASSIGNED
                && $sourceSlot !== null
                && (int) $application->selected_character_id === (int) $sourceSlot->assigned_character_id
            )
            || (
                $application->status === ActivityApplication::STATUS_ON_BENCH
                && $sourceSlot !== null
            );
    }

    private function applicationUnavailableResponse(
        Activity $activity,
        ActivityApplication $application,
    ): JsonResponse {
        $message = in_array($application->status, [
            ActivityApplication::STATUS_CANCELLED,
            ActivityApplication::STATUS_WITHDRAWN,
        ], true)
            ? __('groups.activities.management.messages.application_cancelled_assignment')
            : __('groups.activities.management.messages.application_no_longer_pending_assignment');
        $pendingApplicationCount = $activity->applications()
            ->where('status', ActivityApplication::STATUS_PENDING)
            ->count();
        $removedApplicationIds = [(int) $application->id];

        return response()->json([
            'message' => $message,
            'errors' => [
                'application_id' => [$message],
            ],
            'pending_application_count' => $pendingApplicationCount,
            'queue_application_remove_ids' => $removedApplicationIds,
        ], 422);
    }
}
