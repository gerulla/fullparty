<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuestSelfAssignmentRequest;
use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\Group;
use App\Services\Auth\GuestAccountSession;
use App\Services\Groups\ActivityApplicationWithdrawalService;
use App\Services\Groups\GuestActivityCharacterService;
use App\Services\Groups\GuestSelfAssignmentService;
use App\Services\Groups\GuestSlotJobOptions;
use App\Services\Groups\GuestSlotRegistration;
use App\Services\Runs\RunAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class GuestActivitySelfAssignmentController extends Controller
{
    public function __construct(
        private readonly RunAccessService $access,
        private readonly ActivityApplicationWithdrawalService $withdrawals,
        private readonly GuestSlotRegistration $registrations,
    ) {}

    public function jobs(Request $request, Group $group, Activity $activity, string $lodestoneId, GuestActivityCharacterService $characters, GuestSlotJobOptions $jobs): JsonResponse
    {
        abort_unless($request->user() === null && $this->access->canSelfAssign($group, $activity, null), 404);
        $characters->ensureEligible(['lodestone_id' => $lodestoneId]);

        return response()->json($jobs->forCharacter($lodestoneId))->header('Cache-Control', 'private, no-store');
    }

    public function store(GuestSelfAssignmentRequest $request, Group $group, Activity $activity, ActivitySlot $slot, GuestSelfAssignmentService $service, GuestAccountSession $sessions): JsonResponse
    {
        $guestKey = $sessions->submissionKey($request);
        $registration = $service->assign($group, $activity, $slot, $request->validated(), hash('sha256', $guestKey));
        $sessions->remember($request, $guestKey);
        $request->session()->put("activities.{$activity->id}.guest_slot", $registration->guest_access_token);

        return response()->json([
            ...$this->registrations->details($registration),
            'guest_access_token' => $registration->guest_access_token,
            'manage_url' => $this->registrations->managementUrl($registration),
        ], 201, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function show(Request $request, Group $group, Activity $activity, string $accessToken): JsonResponse|RedirectResponse
    {
        $registration = $this->find($request, $group, $activity, $accessToken);
        if ($request->prefers(['application/json', 'text/html']) === 'text/html') {
            $request->session()->put("activities.{$activity->id}.guest_slot", $accessToken);

            return redirect()->route('groups.activities.overview', [$group, $activity])
                ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        }

        return response()->json($this->registrations->details($registration),
            headers: ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function destroy(Request $request, Group $group, Activity $activity, string $accessToken): JsonResponse
    {
        $registration = $this->find($request, $group, $activity, $accessToken);

        $result = $this->withdrawals->withdraw($registration, null, guestToken: $accessToken);
        if ($request->session()->get("activities.{$activity->id}.guest_slot") === $accessToken) {
            $request->session()->forget("activities.{$activity->id}.guest_slot");
        }

        return response()->json($result,
            headers: ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    private function find(Request $request, Group $group, Activity $activity, string $accessToken): ActivityApplication
    {
        abort_unless($this->access->canParticipate($group, $activity, null)
            && $this->access->canView($group, $activity, $request->user()?->id), 404);

        return $this->registrations->find($activity, $accessToken) ?? abort(404);
    }
}
