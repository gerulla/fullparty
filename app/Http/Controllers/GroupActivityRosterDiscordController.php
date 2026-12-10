<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Character;
use App\Models\Group;
use App\Services\Groups\RosterDiscordLinks;
use Illuminate\Http\JsonResponse;

class GroupActivityRosterDiscordController extends Controller
{
    public function show(Group $group, Activity $activity, RosterDiscordLinks $links): JsonResponse
    {
        $this->authorize('manageDashboard', [$activity, $group]);

        $userIds = Character::query()->select('user_id')->whereNotNull('user_id')
            ->whereIn('id', $activity->slots()->select('assigned_character_id'));
        $discordIds = $links->forUsers($userIds);

        return response()->json(['discord_user_ids' => (object) $discordIds->all()])
            ->header('Cache-Control', 'private, no-store');
    }
}
