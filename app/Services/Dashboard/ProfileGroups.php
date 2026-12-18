<?php

namespace App\Services\Dashboard;

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class ProfileGroups
{
    private function eligible(User $user): Builder
    {
        return Group::query()
            ->where(fn (Builder $groups) => $groups->where('owner_id', $user->id)
                ->orWhereHas('memberships', fn (Builder $members) => $members->where('user_id', $user->id)))
            ->whereDoesntHave('bans', fn (Builder $bans) => $bans->where('user_id', $user->id));
    }

    public function choices(User $user, ?User $viewer, ?array $ids = null, bool $guestSession = false): array
    {
        if ($ids === []) {
            return [];
        }

        $groups = $this->eligible($user)
            ->select(['id', 'name', 'slug', 'owner_id', 'profile_picture_url', 'datacenter', 'is_visible', 'join_mode'])
            ->when($ids !== null, fn (Builder $groups) => $groups->whereKey($ids))
            ->with(['memberships' => fn ($members) => $members->whereIn('user_id', array_filter([$user->id, $viewer?->id]))])
            ->withExists(['bans as viewer_banned' => fn ($bans) => $bans->where('user_id', $viewer?->id)])
            ->with('features:group_id,resource_hub_enabled')
            ->orderBy('name')->orderBy('id')
            ->get();

        return $groups->when($ids !== null, fn ($groups) => $groups->sortBy(fn (Group $group) => array_search($group->id, $ids)))
            ->map(function (Group $group) use ($user, $viewer, $guestSession): array {
                $member = $group->hasMember($viewer?->id);
                $canOpen = ! $guestSession && ($member || $group->allowsPublicDashboardAccess());
                $canReadResources = $member && $viewer->hasVerifiedEmail() && ! $group->viewer_banned && $group->features?->resource_hub_enabled;

                return [
                    'id' => $group->id,
                    'name' => $group->name,
                    'icon' => $group->profile_picture_url,
                    'datacenter' => $group->datacenter,
                    'region' => $group->inferredRegion(),
                    'role' => $group->isOwnedBy($user->id) ? GroupMembership::ROLE_OWNER : $group->memberships->firstWhere('user_id', $user->id)->role,
                    'home_url' => $canOpen ? route('groups.dashboard', $group, false) : null,
                    'calendar_url' => $canOpen ? route('groups.dashboard.activities.index', $group, false) : null,
                    'resources_url' => $canReadResources ? route('groups.dashboard.resources.index', $group, false) : null,
                ];
            })->values()->all();
    }

    public function save(User $user, array $ids): void
    {
        if ($this->eligible($user)->whereKey($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['groups' => __('validation.exists', ['attribute' => 'groups'])]);
        }

        $user->homeProfile()->updateOrCreate([], ['featured_group_ids' => array_map('intval', $ids)]);
    }
}
