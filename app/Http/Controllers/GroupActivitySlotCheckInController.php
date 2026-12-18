<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Group;
use App\Services\Groups\ActivityManagementRealtimeService;
use App\Services\Groups\ActivitySlotAttendanceService;
use App\Services\Groups\ActivitySlotSerializer;
use App\Services\Groups\ActivitySlotStateTokenService;
use App\Services\Groups\GroupActivityAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class GroupActivitySlotCheckInController extends Controller
{
    public function store(
        Group $group,
        Activity $activity,
        ActivitySlot $slot,
        ActivitySlotAttendanceService $attendanceService,
        GroupActivityAuditService $activityAuditService,
        ActivitySlotSerializer $slotSerializer,
        ActivitySlotStateTokenService $slotStateTokenService,
        ActivityManagementRealtimeService $activityManagementRealtimeService,
    ): JsonResponse {
        $this->authorize('manageDashboard', [$activity, $group]);

        if ($activity->status === Activity::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'activity' => __('errors.archived_activities_cannot_be_updated_for_attendance'),
            ]);
        }

        if ((int) $slot->activity_id !== (int) $activity->id) {
            abort(404);
        }

        if (! $slot->assigned_character_id) {
            throw ValidationException::withMessages([
                'slot' => __('errors.only_filled_slots_can_be_checked_in'),
            ]);
        }

        $slot->load(['activity', 'assignedCharacter', 'fieldValues', 'assignments']);
        $validated = request()->validate([
            'expected_slot_state_token' => ['required', 'string'],
        ]);
        $slotStateTokenService->assertMatches($slot, $validated['expected_slot_state_token']);
        $attendanceService->checkInSlot($slot, (int) auth()->id());
        $slot->load(['assignedCharacter', 'fieldValues', 'assignments']);

        $activityAuditService->logAttendanceEvent(
            'checked_in',
            $slot,
            auth()->user(),
            [
                'checked_in_at' => now()->toIso8601String(),
            ],
        );

        $serializedSlot = $slotSerializer->serialize($slot, forEditor: true);
        $activityManagementRealtimeService->broadcastPatch($activity, [
            'updated_slots' => [$serializedSlot],
        ]);

        return response()->json([
            'slot' => $serializedSlot,
        ]);
    }

    public function storeLate(
        Group $group,
        Activity $activity,
        ActivitySlot $slot,
        ActivitySlotAttendanceService $attendanceService,
        GroupActivityAuditService $activityAuditService,
        ActivitySlotSerializer $slotSerializer,
        ActivitySlotStateTokenService $slotStateTokenService,
        ActivityManagementRealtimeService $activityManagementRealtimeService,
    ): JsonResponse {
        $this->authorize('manageDashboard', [$activity, $group]);

        if ($activity->status === Activity::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'activity' => __('errors.archived_activities_cannot_be_updated_for_attendance'),
            ]);
        }

        if ((int) $slot->activity_id !== (int) $activity->id) {
            abort(404);
        }

        if (! $slot->assigned_character_id) {
            throw ValidationException::withMessages([
                'slot' => __('errors.only_filled_slots_can_be_marked_late'),
            ]);
        }

        $slot->load(['activity', 'assignedCharacter', 'fieldValues', 'assignments']);
        $validated = request()->validate([
            'expected_slot_state_token' => ['required', 'string'],
        ]);
        $slotStateTokenService->assertMatches($slot, $validated['expected_slot_state_token']);
        $attendanceService->markLateSlot($slot, (int) auth()->id());
        $slot->load(['assignedCharacter', 'fieldValues', 'assignments']);

        $activityAuditService->logAttendanceEvent(
            'marked_late',
            $slot,
            auth()->user(),
            [
                'checked_in_at' => now()->toIso8601String(),
            ],
        );

        $serializedSlot = $slotSerializer->serialize($slot, forEditor: true);
        $activityManagementRealtimeService->broadcastPatch($activity, [
            'updated_slots' => [$serializedSlot],
        ]);

        return response()->json([
            'slot' => $serializedSlot,
        ]);
    }

    public function undo(
        Group $group,
        Activity $activity,
        ActivitySlot $slot,
        ActivitySlotAttendanceService $attendanceService,
        GroupActivityAuditService $activityAuditService,
        ActivitySlotSerializer $slotSerializer,
        ActivitySlotStateTokenService $slotStateTokenService,
        ActivityManagementRealtimeService $activityManagementRealtimeService,
    ): JsonResponse {
        $this->authorize('manageDashboard', [$activity, $group]);

        if ($activity->status === Activity::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'activity' => __('errors.archived_activities_cannot_be_updated_for_attendance'),
            ]);
        }

        if ((int) $slot->activity_id !== (int) $activity->id) {
            abort(404);
        }

        if (! $slot->assigned_character_id) {
            throw ValidationException::withMessages([
                'slot' => __('errors.only_filled_slots_can_undo_check_in'),
            ]);
        }

        $slot->load(['activity', 'assignedCharacter', 'fieldValues', 'assignments']);
        $validated = request()->validate([
            'expected_slot_state_token' => ['required', 'string'],
        ]);
        $slotStateTokenService->assertMatches($slot, $validated['expected_slot_state_token']);
        $assignment = $attendanceService->undoCheckInSlot($slot);

        if (! $assignment) {
            throw ValidationException::withMessages([
                'slot' => __('errors.only_checked_in_or_late_slots_can_undo_check_in'),
            ]);
        }

        $slot->load(['assignedCharacter', 'fieldValues', 'assignments']);

        $activityAuditService->logAttendanceEvent(
            'check_in_reverted',
            $slot,
            auth()->user(),
        );

        $serializedSlot = $slotSerializer->serialize($slot, forEditor: true);
        $activityManagementRealtimeService->broadcastPatch($activity, [
            'updated_slots' => [$serializedSlot],
        ]);

        return response()->json([
            'slot' => $serializedSlot,
        ]);
    }

    public function storeGroup(
        Request $request,
        Group $group,
        Activity $activity,
        ActivitySlotAttendanceService $attendanceService,
        GroupActivityAuditService $activityAuditService,
        ActivitySlotSerializer $slotSerializer,
        ActivityManagementRealtimeService $activityManagementRealtimeService,
    ): JsonResponse {
        $this->authorize('manageDashboard', [$activity, $group]);

        if ($activity->status === Activity::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'activity' => __('errors.archived_activities_cannot_be_updated_for_attendance'),
            ]);
        }

        $validated = $request->validate([
            'group_key' => ['required', 'string'],
            'expected_slot_state_tokens' => ['required', 'array'],
            'expected_slot_state_tokens.*' => ['required', 'string'],
        ]);

        $slots = $attendanceService->checkInGroup(
            $activity,
            (string) $validated['group_key'],
            (int) auth()->id(),
            $validated['expected_slot_state_tokens'],
        );

        if ($slots->isNotEmpty()) {
            $activityAuditService->logGroupAttendanceEvent(
                'group_checked_in',
                $activity,
                (string) (($slots->first()->group_label['en'] ?? $validated['group_key'])),
                auth()->user(),
                [
                    'checked_in_count' => $slots->count(),
                ],
            );
        }

        $serializedSlots = $slots
            ->map(fn (ActivitySlot $slot) => $slotSerializer->serialize($slot, forEditor: true))
            ->values()
            ->all();

        $activityManagementRealtimeService->broadcastPatch($activity, [
            'updated_slots' => $serializedSlots,
        ]);

        return response()->json([
            'slots' => $serializedSlots,
        ]);
    }
}
