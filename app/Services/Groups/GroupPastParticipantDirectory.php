<?php

namespace App\Services\Groups;

use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class GroupPastParticipantDirectory
{
    public function __construct(
        private readonly GroupPastParticipants $participants,
        private readonly GroupUserNoteVisibilityService $notes,
    ) {}

    public function forGroup(Group $group, User $viewer): Collection
    {
        $records = $this->participants->attendance($group)
            ->where('attendance.user_id', '!=', $group->owner_id)
            ->whereNotIn('attendance.user_id', $group->memberships()->select('user_id'))
            ->whereNotIn('attendance.user_id', $group->bans()->whereNotNull('user_id')->select('user_id'))
            ->orderByDesc('run_at')->orderByDesc('assignment_id')->get();
        $byUser = $records->groupBy('user_id');
        $users = User::query()->whereKey($byUser->keys())->whereNull('banned_at')
            ->with('homeProfile')->get()->keyBy('id');
        $characters = Character::query()->whereKey($records->pluck('character_id')->unique())->get([
            'id', 'user_id', 'name', 'world', 'datacenter', 'avatar_url', 'is_primary',
        ])->keyBy('id');
        $visible = $this->notes->loadVisibleNotesForTargets($group, $viewer->id, $users->keys());

        return $byUser->only($users->keys()->all())->map(function ($runs, $id) use ($users, $characters, $group, $viewer, $visible) {
            $user = $users[$id];
            $participatingCharacters = $runs->pluck('character_id')->unique()
                ->map(fn ($characterId) => $characters->get($characterId))->filter();

            return [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $user->avatar_url,
                'home_background_image_url' => $user->homeProfile?->background_image_url,
                'last_attended_at' => Carbon::parse($runs->first()->run_at)->toIso8601String(),
                'participated_run_count' => $runs->pluck('activity_id')->unique()->count(),
                'characters' => $participatingCharacters->map(fn (Character $character) => [
                    ...$character->only(['id', 'name', 'world', 'datacenter', 'avatar_url']),
                    'is_primary' => $character->user_id === $user->id && (bool) $character->is_primary,
                ])->values(),
                'note_summary' => $this->notes->serializeVisibleNoteSummaryForUser(
                    $group, $user, $viewer->id, $visible['group_notes_by_user_id'], $visible['shared_notes_by_user_id'],
                ),
            ];
        })->values();
    }
}
