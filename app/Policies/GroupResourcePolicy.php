<?php

namespace App\Policies;

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\GroupResource;
use App\Models\GroupResourceImage;
use App\Models\GroupResourceLibrary;
use App\Models\GroupResourceRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class GroupResourcePolicy
{
    /** Published resources available through either the public reader or the viewer's group library. */
    public function readablePublications(?int $viewerId): Builder
    {
        return GroupResource::query()->withAvailableSource()->where('status', 'published')->whereNotNull('published_revision_id')
            ->whereIn('access_level', GroupResource::ACCESS_LEVELS)
            ->whereHas('group.features', fn (Builder $features) => $features->where('resource_hub_enabled', true))
            ->where(function (Builder $resources) use ($viewerId) {
                $resources->where(fn (Builder $public) => $public->where('access_level', 'everyone')
                    ->whereHas('group', fn (Builder $group) => $group
                        ->whereHas('resourceLibrary', fn (Builder $library) => $library->where('visibility', 'public'))
                        ->when(GroupResourceLibrary::DEFAULT_VISIBILITY === 'public', fn (Builder $default) => $default->orWhereDoesntHave('resourceLibrary'))));

                if ($viewerId !== null) {
                    $resources->orWhereHas('group', fn (Builder $group) => $this->scopeMemberReader($group, $viewerId));
                }
            });
    }

    private function scopeMemberReader(Builder $groups, int $viewerId): Builder
    {
        $membership = fn (Builder $members) => $members->where('user_id', $viewerId)
            ->where(fn (Builder $level) => $level->where('group_resources.access_level', 'everyone')
                ->orWhere('role', GroupMembership::ROLE_ADMIN)
                ->orWhere(fn (Builder $mods) => $mods->where('role', GroupMembership::ROLE_MODERATOR)
                    ->where('group_resources.access_level', 'moderator')));

        return $groups->whereDoesntHave('bans', fn (Builder $bans) => $bans->where('user_id', $viewerId))
            ->where(fn (Builder $allowed) => $allowed->where('owner_id', $viewerId)->orWhereHas('memberships', $membership));
    }

    public function library(?User $user, Group $group): bool
    {
        return $user && $group->featureEnabled('resource_hub_enabled') && $group->hasMember($user->id) && ! $group->isBanned($user->id);
    }

    public function manageLibrary(User $user, Group $group): bool
    {
        return $this->library($user, $group) && $group->hasModeratorAccess($user->id);
    }

    public function configure(User $user, Group $group): bool
    {
        return $this->library($user, $group) && $group->hasAdminAccess($user->id);
    }

    public function levels(?User $user, Group $group): array
    {
        if (! $this->library($user, $group)) {
            return [];
        }

        return $group->hasAdminAccess($user->id) ? GroupResource::ACCESS_LEVELS : ($group->hasModeratorAccess($user->id) ? ['everyone', 'moderator'] : ['everyone']);
    }

    public function view(User $user, GroupResource $resource): bool
    {
        return ! $resource->moderation_hidden_at && $resource->status === 'published' && $resource->published_revision_id !== null && in_array($resource->access_level, $this->levels($user, $resource->group), true);
    }

    public function manage(User $user, GroupResource $resource): bool
    {
        return $this->manageLibrary($user, $resource->group) && in_array($resource->management_access_level, $this->levels($user, $resource->group), true);
    }

    public function useImage(User $user, GroupResourceImage $image, GroupResource $resource): bool
    {
        return (int) $image->group_id === (int) $resource->group_id && $this->manage($user, $resource)
            && $this->manageableImages($user, $resource->group)->whereKey($image->id)->exists();
    }

    public function manageableImages(User $user, Group $group): Builder
    {
        $query = GroupResourceImage::where('group_id', $group->id)->whereNull('moderation_hidden_at');
        if (! $this->manageLibrary($user, $group)) {
            return $query->whereRaw('1 = 0');
        }
        $levels = $this->levels($user, $group);
        if (in_array('admin', $levels, true)) {
            return $query;
        }
        $resources = GroupResource::where('group_id', $group->id)->whereIn('management_access_level', $levels)->get(['id', 'working_copy->image_ids as usable_image_ids']);
        $ids = $resources->modelKeys();
        $imageIds = $resources->flatMap(fn ($resource) => json_decode($resource->usable_image_ids ?? '[]', true) ?? []);
        // A resource may have been downgraded from Admin access. Only accessible revisions can grant image access.
        $revisions = GroupResourceRevision::whereIn('resource_id', $ids)->whereIn('snapshot->access_level', $levels)->get(['snapshot->image_ids as usable_image_ids']);
        $imageIds = $imageIds->merge($revisions->flatMap(fn ($revision) => json_decode($revision->usable_image_ids ?? '[]', true) ?? []))->unique()->values()->all();

        return $query->where(function (Builder $query) use ($levels, $ids, $imageIds, $user) {
            $query->where(fn (Builder $query) => $query->whereNull('resource_id')->where('library_upload', true)->whereIn('access_level', $levels))
                ->orWhere(fn (Builder $query) => $query->whereIn('resource_id', $ids)->where('uploader_user_id', $user->id)->whereIn('access_level', $levels))
                ->orWhereIn('uuid', $imageIds);
        });
    }
}
