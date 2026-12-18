<?php

namespace App\Services\Groups;

use App\Models\Character;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;

class PartyFinderCharacterOptions
{
    public function forGroup(Group $group, User $viewer, string $search, int $page): array
    {
        $characters = Character::query()
            ->leftJoin('group_memberships as membership', function (JoinClause $join) use ($group) {
                $join->on('membership.user_id', '=', 'characters.user_id')->where('membership.group_id', $group->id);
            })
            ->where(fn ($query) => $query->whereIn('characters.user_id', [$viewer->id, $group->owner_id])
                ->orWhereNotNull('membership.id'))
            ->where('characters.world', '<>', '')
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereLike('characters.name', "%{$search}%")->orWhereLike('characters.world', "%{$search}%")))
            ->select('characters.id', 'characters.name', 'characters.world', 'characters.avatar_url')
            ->selectRaw('case
                when characters.user_id = ? then 0
                when characters.user_id = ? or membership.role in (?, ?) then 1
                when membership.role = ? then 2
                else 3 end as priority', [
                $viewer->id, $group->owner_id, GroupMembership::ROLE_OWNER, GroupMembership::ROLE_ADMIN, GroupMembership::ROLE_MODERATOR,
            ])
            ->orderBy('priority')
            ->orderByRaw('case when characters.user_id = ? and characters.is_primary then 0 else 1 end', [$viewer->id])
            ->orderByRaw('lower(characters.name), lower(characters.world)')
            ->orderBy('characters.id')
            ->simplePaginate(40, page: $page);

        return [
            'characters' => $characters->getCollection()->map(fn (Character $character) => [
                'id' => $character->id,
                'name' => $character->name,
                'world' => $character->world,
                'avatar_url' => $character->avatar_url,
                'group' => ['own', 'admins', 'moderators', 'members'][(int) $character->priority],
            ]),
            'has_more' => $characters->hasMorePages(),
        ];
    }
}
