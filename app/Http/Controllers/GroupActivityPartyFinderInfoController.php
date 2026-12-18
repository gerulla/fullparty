<?php

namespace App\Http\Controllers;

use App\Http\Requests\PublishActivityPartyFinderInfoRequest;
use App\Http\Resources\ActivityPartyFinderInfoResource;
use App\Models\Activity;
use App\Models\Group;
use App\Services\Groups\ActivityPartyFinderInfoService;
use App\Services\Groups\PartyFinderCharacterOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupActivityPartyFinderInfoController extends Controller
{
    public function characters(Request $request, Group $group, Activity $activity, PartyFinderCharacterOptions $options): JsonResponse
    {
        $this->authorize('manageDashboard', [$activity, $group]);
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:128'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        return response()->json($options->forGroup($group, $request->user(), trim($input['search'] ?? ''), (int) ($input['page'] ?? 1)));
    }

    public function store(
        PublishActivityPartyFinderInfoRequest $request,
        Group $group,
        Activity $activity,
        ActivityPartyFinderInfoService $partyFinderInfoService,
    ): JsonResponse {
        $this->authorize('manageDashboard', [$activity, $group]);

        $info = $partyFinderInfoService->publish(
            $activity,
            $request->user(),
            $request->validated(),
        );

        return ActivityPartyFinderInfoResource::make($info)
            ->response()
            ->setStatusCode(200);
    }
}
