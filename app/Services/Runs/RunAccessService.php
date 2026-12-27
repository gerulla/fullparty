<?php

namespace App\Services\Runs;

use App\Models\Activity;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Participant run access, independent of group discovery and join mode.
 * Management permissions, capacity, character eligibility and token ownership
 * remain with their respective policies and workflows.
 */
final class RunAccessService
{
    /**
     * Notifications run outside HTTP middleware and may start from stale relations.
     * Recheck both account bans and run access before disclosing run details.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    public function filterViewers(Activity $activity, Collection $users): Collection
    {
        if ($users->isEmpty()) {
            return $users;
        }

        $recipientIds = $users->modelKeys();
        $group = $activity->group()->with([
            'memberships' => fn ($query) => $query->whereIn('user_id', $recipientIds),
            'bans' => fn ($query) => $query->whereIn('user_id', $recipientIds),
        ])->firstOrFail();

        return User::query()->whereKey($recipientIds)->whereNull('banned_at')->get()
            ->filter(fn (User $user): bool => $this->canView($group, $activity, $user->id))->values();
    }

    public function canView(Group $group, Activity $activity, ?int $userId): bool
    {
        if ((int) $activity->group_id !== (int) $group->id || $group->isBanned($userId)) {
            return false;
        }

        $organizer = $userId !== null && (int) $activity->organized_by_user_id === $userId;
        if (Activity::isModeratorOnlyStatus($activity->status)) {
            return $organizer || $group->hasModeratorAccess($userId);
        }

        return $activity->is_public || $organizer || $group->hasMember($userId);
    }

    public function canParticipate(Group $group, Activity $activity, ?int $userId): bool
    {
        return ! $activity->isExternal() && $this->canView($group, $activity, $userId)
            && ($userId !== null || $activity->allow_guest_applications);
    }

    public function canApply(Group $group, Activity $activity, ?int $userId): bool
    {
        return $activity->needs_application && $activity->acceptsApplications()
            && $this->canParticipate($group, $activity, $userId);
    }

    public function canSelfAssign(Group $group, Activity $activity, ?int $userId): bool
    {
        return ! $activity->needs_application && ! $activity->isArchived()
            && $this->canParticipate($group, $activity, $userId);
    }

    /** Whether a signed-in viewer of this run has an application or can still join. */
    public static function hasDiscoveryAction(Activity $activity, bool $hasApplication, bool $hasOpenMainSlot, bool $hasOwnMainSlot): bool
    {
        if ($activity->isExternal()) {
            return ! $activity->isArchived();
        }
        if ($hasApplication || ! $hasOpenMainSlot) {
            return $hasApplication;
        }

        return $activity->needs_application
            ? $activity->acceptsApplications()
            : ! $activity->isArchived() && ! $hasOwnMainSlot;
    }

    /**
     * Available participant actions shared by overview and application responses.
     *
     * @return array{can_apply: bool, can_apply_as_guest: bool, can_self_assign: bool, can_self_assign_as_guest: bool, requires_login: bool}
     */
    public function participationPermissions(Group $group, Activity $activity, ?int $userId): array
    {
        $canApplyAsGuest = $userId === null && $this->canApply($group, $activity, null);
        $canSelfAssignAsGuest = $userId === null && $this->canSelfAssign($group, $activity, null);
        $joiningOpen = $activity->needs_application ? $activity->acceptsApplications() : ! $activity->isArchived();

        return [
            'can_apply' => $userId !== null && $this->canApply($group, $activity, $userId),
            'can_apply_as_guest' => $canApplyAsGuest,
            'can_self_assign' => $userId !== null && $this->canSelfAssign($group, $activity, $userId),
            'can_self_assign_as_guest' => $canSelfAssignAsGuest,
            'requires_login' => $userId === null && $joiningOpen && ! $canApplyAsGuest && ! $canSelfAssignAsGuest
                && $this->canView($group, $activity, null),
        ];
    }

    /** Resolve partial edits against the locked run. After scheduling, access can only widen. */
    public function accessUpdates(Activity $activity, array $input): array
    {
        $fields = array_intersect_key($input, array_flip(['is_public', 'allow_guest_applications']));
        if ($fields === []) {
            return [];
        }

        $public = (bool) ($fields['is_public'] ?? $activity->is_public);
        $guests = (bool) ($fields['allow_guest_applications'] ?? $activity->allow_guest_applications);
        if ($activity->status === Activity::STATUS_DRAFT) {
            return [
                'is_public' => $public,
                'allow_guest_applications' => ! $activity->isExternal() && $public && $guests,
            ];
        }

        $errors = [];
        if ($activity->is_public && ! $public) {
            $errors['is_public'] = __('errors.run_access_settings_locked');
        }
        if ($activity->allow_guest_applications && ! $guests) {
            $errors['allow_guest_applications'] = __('errors.run_guest_access_locked');
        } elseif (($fields['allow_guest_applications'] ?? false) && (! $public || $activity->isExternal())) {
            $errors['allow_guest_applications'] = __('errors.run_guest_access_unavailable');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $fields;
    }

    /**
     * Apply before limits/pagination so inaccessible runs cannot consume results.
     * Keep this SQL equivalent to canView; the access matrix tests cover both.
     * Read-only member integrations can explicitly exclude all drafts.
     *
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public function scopeVisibleTo(Builder $query, ?int $userId, bool $includeDrafts = true): Builder
    {
        return $query
            ->whereHas('group', fn (Builder $groups) => $groups
                ->when($userId !== null, fn (Builder $groups) => $groups
                    ->whereDoesntHave('bans', fn (Builder $bans) => $bans->where('user_id', $userId))))
            ->where(function (Builder $runs) use ($userId, $includeDrafts): void {
                $runs->where(function (Builder $published) use ($userId): void {
                    $published->whereNotIn('activities.status', Activity::MODERATOR_ONLY_STATUSES)
                        ->where(function (Builder $audience) use ($userId): void {
                            $audience->where('activities.is_public', true);
                            if ($userId !== null) {
                                $audience->orWhere('activities.organized_by_user_id', $userId)
                                    ->orWhereHas('group', fn (Builder $groups) => $this->scopeGroupMember($groups, $userId));
                            }
                        });
                });

                if ($includeDrafts && $userId !== null) {
                    $runs->orWhere(function (Builder $drafts) use ($userId): void {
                        $drafts->whereIn('activities.status', Activity::MODERATOR_ONLY_STATUSES)
                            ->where(fn (Builder $audience) => $audience
                                ->where('activities.organized_by_user_id', $userId)
                                ->orWhereHas('group', fn (Builder $groups) => $this->scopeGroupMember($groups, $userId, moderatorsOnly: true)));
                    });
                }
            });
    }

    private function scopeGroupMember(Builder $query, int $userId, bool $moderatorsOnly = false): Builder
    {
        return $query->where(fn (Builder $groups) => $groups->where('owner_id', $userId)
            ->orWhereHas('memberships', fn (Builder $members) => $members->where('user_id', $userId)
                ->when($moderatorsOnly, fn (Builder $members) => $members
                    ->whereIn('role', [GroupMembership::ROLE_ADMIN, GroupMembership::ROLE_MODERATOR]))));
    }
}
