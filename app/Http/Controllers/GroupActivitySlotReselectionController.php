<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Group;
use App\Services\Groups\ActivityManagementRealtimeService;
use App\Services\Groups\ActivitySlotFieldReselectionService;
use App\Services\Groups\ActivitySlotSerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupActivitySlotReselectionController extends Controller
{
    public function __invoke(
        Request $request,
        Group $group,
        Activity $activity,
        ActivitySlot $slot,
        ActivitySlotFieldReselectionService $reselection,
        ActivitySlotSerializer $serializer,
        ActivityManagementRealtimeService $realtime,
    ): JsonResponse {
        $this->authorize('manageDashboard', [$activity, $group]);
        abort_unless((int) $slot->activity_id === (int) $activity->id, 404);
        $selection = $request->validate([
            'expected_slot_state_token' => ['required', 'string'],
            'reselection' => ['required', 'in:slot,unrestricted'],
            'raid_position' => ['required_without_all:character_class_id,phantom_job_id', 'prohibits:character_class_id,phantom_job_id', 'string', 'max:255'],
            'character_class_id' => ['required_without_all:raid_position,phantom_job_id', 'prohibits:phantom_job_id', 'integer', 'min:1'],
            'phantom_job_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $reselection->update($slot, $selection, $request->user());
        $updated = $serializer->serialize($slot->fresh(['fieldValues', 'assignments', 'assignedCharacter']), forEditor: true);
        $patch = ['updated_slots' => [$updated], 'queue_application_sync_ids' => array_values(array_filter([$updated['assignment_application_id']]))];
        $realtime->broadcastPatch($activity, $patch);

        return response()->json($patch);
    }
}
