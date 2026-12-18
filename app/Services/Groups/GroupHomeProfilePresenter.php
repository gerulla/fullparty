<?php

namespace App\Services\Groups;

use App\Models\Group;
use App\Support\Groups\GroupDiscoveryBadgePalette;

class GroupHomeProfilePresenter
{
    public function __construct(private readonly GroupDiscoveryBadgePalette $badgePalette) {}

    public function forGroup(Group $group): array
    {
        $group->loadMissing('owner.primaryCharacter');
        $owner = $group->owner;

        return [
            'id' => $group->id,
            'name' => $group->name,
            'description' => $group->description,
            'profile_picture_url' => $group->profile_picture_url,
            'banner_image_url' => $group->banner_image_url,
            'discord_invite_url' => $group->discord_invite_url,
            'datacenter' => $group->datacenter,
            'region' => $group->inferredRegion(),
            'is_visible' => $group->is_visible,
            'slug' => $group->slug,
            'group_type' => $group->group_type,
            'join_mode' => $group->join_mode,
            'primary_focuses' => $group->primary_focuses ?? [],
            'experience_expectation' => $group->experience_expectation,
            'voice_expectation' => $group->voice_expectation,
            'preferred_languages' => $group->preferred_languages ?? [],
            'tags' => $group->tags ?? [],
            'active_timezone' => $group->active_timezone,
            'active_days' => $group->active_days ?? [],
            'active_start_time' => $group->active_start_time,
            'active_end_time' => $group->active_end_time,
            'badge_meta' => $this->badgePalette->badgeMetaForGroup($group),
            'owner' => [
                'id' => $owner?->id,
                'name' => $owner?->primaryCharacter?->name ?? $owner?->name,
                'avatar_url' => $owner?->primaryCharacter?->avatar_url ?? $owner?->avatar_url,
            ],
        ];
    }
}
