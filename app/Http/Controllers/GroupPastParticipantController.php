<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\User;
use App\Services\Groups\GroupMemberActivitySummaryService;
use App\Services\Groups\GroupPastParticipantDirectory;
use App\Services\Groups\GroupPastParticipants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GroupPastParticipantController extends Controller
{
    public function __construct(private readonly GroupPastParticipants $participants) {}

    public function index(Request $request, Group $group, GroupPastParticipantDirectory $directory): Response
    {
        $viewer = $request->user();
        abort_unless($group->hasModeratorAccess($viewer->id) && ! $group->isBanned($viewer->id), 403);

        return Inertia::render('Dashboard/Groups/Members/PastParticipants', [
            'groupSlug' => $group->slug,
            'participants' => $directory->forGroup($group, $viewer),
        ]);
    }

    public function activitySummary(Request $request, Group $group, User $user, GroupMemberActivitySummaryService $summary): JsonResponse
    {
        abort_unless($group->hasModeratorAccess($request->user()->id) && ! $group->isBanned($request->user()->id), 403);
        abort_if($group->hasMember($user->id) || $group->isBanned($user->id) || $user->banned_at, 404);
        $assignmentIds = $this->participants->attendance($group)->where('attendance.user_id', $user->id)
            ->selectRaw('MAX(assignment_id) as representative_id, MAX(run_at) as last_attended_at')
            ->groupBy('activity_id')->orderByDesc('last_attended_at')->orderByDesc('representative_id')
            ->limit(30)->pluck('representative_id');
        abort_if($assignmentIds->isEmpty(), 404);

        return response()->json(['data' => $summary->forAttendee($group, $assignmentIds)]);
    }
}
