<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Group;
use Illuminate\Support\Collection;

final class RunNonMembers
{
    public function __construct(
        private readonly ActivitySlotStateTokenService $placements,
        private readonly ActivitySlotKind $kinds,
        private readonly RosterDiscordLinks $discord,
    ) {}

    public function forRun(Group $group, Activity $activity): Collection
    {
        $slots = $activity->slots()->whereNotNull('assigned_character_id')->with([
            'assignedCharacter:id,user_id,name,world,avatar_url',
            'assignments' => fn ($query) => $query->whereNull('ended_at')->with('application:id,user_id'),
        ])->get();

        $players = $slots->map(function (ActivitySlot $slot) {
            $placement = $this->placements->resolveActiveAssignment($slot);
            $character = $slot->assignedCharacter;
            // A guest placement belongs to its applicant even if the character is later claimed.
            $userId = $placement?->application_id ? $placement->application?->user_id : $character->user_id;

            return [
                'slot_id' => $slot->id,
                'user_id' => $userId,
                'name' => $character->name,
                'world' => $character->world,
                'avatar_url' => $character->avatar_url,
                'kind' => $this->kinds->isBench($slot) ? ActivitySlot::SLOT_KIND_BENCH : ($slot->slot_kind ?? ActivitySlot::SLOT_KIND_ROSTER),
                'party' => $this->kinds->isFillIn($slot) ? $slot->filled_group_label : $slot->group_label,
                'guest' => $userId === null,
            ];
        });

        $memberIds = $group->memberships()->whereIn('user_id', $players->pluck('user_id')->filter())
            ->pluck('user_id')->push($group->owner_id)->flip();
        $outside = $players->reject(fn (array $player) => $player['user_id'] !== null && $memberIds->has($player['user_id']));
        $linked = $this->discord->forUsers($outside->pluck('user_id')->filter()->unique());

        return $outside->map(function (array $player) use ($linked) {
            $player['discord_linked'] = $player['user_id'] !== null && $linked->has($player['user_id']);
            unset($player['user_id']);

            return $player;
        })->sortBy(fn (array $player) => [
            $player['kind'] === ActivitySlot::SLOT_KIND_BENCH,
            $player['discord_linked'],
            mb_strtolower($player['name']),
        ])->values();
    }
}
