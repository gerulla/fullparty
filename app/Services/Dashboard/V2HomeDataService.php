<?php

namespace App\Services\Dashboard;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\Character;
use App\Models\CharacterTransferRun;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\GuestAccount;
use App\Models\User;
use App\Services\Runs\RunAccessService;
use App\Services\Runs\RunBookmarkState;
use App\Services\Runs\RunCardPresenter;
use App\Services\Runs\RunParticipationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class V2HomeDataService
{
    public function __construct(
        private readonly RunAccessService $runAccess,
        private readonly RunParticipationService $participation,
        private readonly RunCardPresenter $cards,
    ) {}

    private const UPCOMING_STATUSES = [
        Activity::STATUS_SCHEDULED,
        Activity::STATUS_ASSIGNED,
        Activity::STATUS_UPCOMING,
    ];

    /** @return array<string, mixed> */
    public function user(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'avatar_url' => $user->avatar_url,
            'characters' => Character::query()
                ->where('user_id', $user->id)
                ->orderByDesc('is_primary')
                ->orderBy('name')
                ->orderBy('id')
                ->get()
                ->map(fn (Character $character): array => [
                    'id' => $character->id,
                    'name' => $character->name,
                    'world' => $character->world,
                    'datacenter' => $character->datacenter,
                    'lodestone_id' => $character->lodestone_id,
                    'avatar_url' => $character->avatar_url,
                    'is_primary' => (bool) $character->is_primary,
                    'verified_at' => $character->verified_at?->toIso8601String(),
                    'claimed_at' => $character->claimed_at?->toIso8601String(),
                ])->all(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function applications(User $user): array
    {
        return $this->characterApplications($user, history: false);
    }

    /** @return array<int, array<string, mixed>> */
    public function applicationHistory(User $user): array
    {
        return $this->characterApplications($user, history: true);
    }

    /** @return array<int, array<string, mixed>> */
    private function characterApplications(User $user, bool $history): array
    {
        $direction = $history ? 'desc' : 'asc';
        $characterIds = Character::where('user_id', $user->id)->pluck('id');
        $query = ActivityApplication::query()
            ->join('activities', 'activities.id', '=', 'activity_applications.activity_id')
            ->where(function ($query) use ($user, $history) {
                $query->where('activity_applications.user_id', $user->id);
                if ($history) {
                    $query->orWhereIn('activity_applications.id', CharacterTransferRun::query()->select('application_id')
                        ->where('category', 'history')->where('choice', 'keep')
                        ->whereHas('transfer', fn ($transfer) => $transfer->where('to_user_id', $user->id)));
                }
            })
            ->whereIn('activity_applications.selected_character_id', $characterIds)
            ->where('activities.starts_at', $history ? '<' : '>=', now())
            ->when($history,
                fn (Builder $query) => $query->where('activities.status', '!=', Activity::STATUS_DRAFT),
                fn (Builder $query) => $query->whereIn('activities.status', self::UPCOMING_STATUSES)
                    ->where('activities.is_completed', false))
            ->whereHas('activity.group', fn (Builder $query) => $this->excludeBannedGroups($query, $user));

        // Limit each character in SQL, rather than letting one character consume the whole panel.
        $ranked = (clone $query)->select('activity_applications.id')->selectRaw(
            "ROW_NUMBER() OVER (PARTITION BY activity_applications.selected_character_id
                ORDER BY activities.starts_at {$direction}, activity_applications.id {$direction}) AS character_rank"
        );

        return $query->select('activity_applications.*')
            ->whereIn('activity_applications.id', DB::query()->fromSub($ranked, 'ranked_applications')
                ->select('id')->where('character_rank', '<=', 4))
            ->with([
                'activity.group',
                'activity.activityTypeVersion',
                'activity.slots' => fn ($query) => $query->whereIn('assigned_character_id', $characterIds)
                    ->select('id', 'activity_id', 'assigned_character_id', 'slot_kind', 'group_key'),
                'activity.slotAssignments' => fn ($query) => $query
                    ->whereIn('character_id', $characterIds)->orderByDesc('assigned_at')->orderByDesc('id')
                    ->select('id', 'activity_id', 'character_id', 'activity_slot_id', 'attendance_status', 'assigned_at', 'ended_at'),
                'activity.slotAssignments.slot:id,slot_kind',
            ])
            ->orderBy('activities.starts_at', $direction)
            ->orderBy('activity_applications.id', $direction)
            ->get()
            ->map(fn (ActivityApplication $application): array => $this->applicationSummary(
                $application, $this->participation->applicationStatus($application, $history), $this->applicationHref($application, $user),
            ))->all();
    }

    private function applicationSummary(ActivityApplication $application, string $status, ?string $href): array
    {
        return [
            'id' => $application->id,
            'status' => $application->status,
            'display_status' => $status,
            'submitted_at' => $application->submitted_at?->toIso8601String(),
            'selected_character_id' => $application->selected_character_id,
            'character' => [
                'name' => $application->applicant_character_name,
                'world' => $application->applicant_world,
                'avatar_url' => $application->applicant_avatar_url,
            ],
            'run' => $this->serializeRun($application->activity),
            'can_view_run' => $href !== null,
            'href' => $href,
        ];
    }

    public function guestApplicationPage(GuestAccount $guest, bool $history): array
    {
        $page = $this->guestApplications($guest, $history)
            ->with(['activity.group', 'activity.activityTypeVersion'])
            ->simplePaginate(4, pageName: $history ? 'history_page' : 'upcoming_page')->withQueryString();

        return [
            'items' => $page->getCollection()->map(function (ActivityApplication $application) use ($history): array {
                $run = $application->activity;
                $params = ['group' => $run->group, 'activity' => $run];
                if ($run->needs_application && $run->allow_guest_applications && ! $run->isArchived()
                    && $application->guest_access_token && in_array($application->status, ActivityApplication::ACTIVE_STATUSES, true)) {
                    $params += ['view' => 'application', 'application_id' => $application->id];
                }

                return $this->applicationSummary($application, $this->participation->guestApplicationStatus($application, $history),
                    route('groups.activities.overview', $params, false));
            })->all(),
            'previous' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ];
    }

    public function guestUpcomingRuns(GuestAccount $guest): array
    {
        $applications = $this->guestApplications($guest, history: false)
            ->whereIn('activity_applications.status', ActivityApplication::ACTIVE_STATUSES)
            ->with('activity')->limit(10)->get();
        $runs = new Collection($applications->pluck('activity')->all());
        $cards = $this->cards->cards($runs, null);

        return $applications->map(fn (ActivityApplication $application) => [
            ...$cards[$application->activity_id],
            'participation_status' => $this->participation->guestApplicationStatus($application, false),
            'group' => [...$cards[$application->activity_id]['group'], 'dashboard_href' => route('login', absolute: false)],
        ])->all();
    }

    private function guestApplications(GuestAccount $guest, bool $history): Builder
    {
        $direction = $history ? 'desc' : 'asc';
        $visible = $this->runAccess->scopeVisibleTo(Activity::query(), null)->select('activities.id');

        return $guest->applications()->getQuery()->select('activity_applications.*')
            ->join('activities', 'activities.id', '=', 'activity_applications.activity_id')
            ->whereIn('activities.id', $visible)
            ->when($history,
                fn ($query) => $query->where(fn ($runs) => $runs->where('activities.starts_at', '<', now())
                    ->orWhereIn('activities.status', Activity::ARCHIVED_STATUSES)->orWhere('activities.is_completed', true)),
                fn ($query) => $query->where(fn ($dates) => $dates->whereNull('activities.starts_at')->orWhere('activities.starts_at', '>=', now()))
                    ->whereNotIn('activities.status', Activity::ARCHIVED_STATUSES)
                    ->where('activities.is_completed', false))
            ->with('latestPlacement.slot:id,slot_kind,group_key,assigned_character_id')
            ->orderByRaw('CASE WHEN activities.starts_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('activities.starts_at', $direction)->orderBy('activity_applications.id', $direction);
    }

    private function applicationHref(ActivityApplication $application, User $user): ?string
    {
        $activity = $application->activity;
        if (! $this->runAccess->canView($activity->group, $activity, $user->id)) {
            return null;
        }

        return route((int) $application->user_id === (int) $user->id
            ? 'groups.activities.application' : 'groups.activities.overview', [
                'locale' => app()->getLocale(), 'group' => $activity->group->slug, 'activity' => $activity->id,
            ], false);
    }

    /** @return array<int, array<string, mixed>> */
    public function groups(User $user): array
    {
        $now = CarbonImmutable::now();

        return Group::query()
            ->where(fn (Builder $query) => $query
                ->where('owner_id', $user->id)
                ->orWhereHas('memberships', fn (Builder $membership) => $membership->where('user_id', $user->id)))
            ->where(fn (Builder $query) => $this->excludeBannedGroups($query, $user))
            ->with(['memberships' => fn ($query) => $query->where('user_id', $user->id)])
            ->withMax(['activities as last_run_update_at' => fn (Builder $query) => $query
                ->whereNotIn('status', Activity::MODERATOR_ONLY_STATUSES)
                ->where('updated_at', '<=', $now)], 'updated_at')
            ->withMax(['activities as last_run_completed_at' => fn (Builder $query) => $query
                ->where('status', Activity::STATUS_COMPLETE)
                ->where('completed_at', '<=', $now)], 'completed_at')
            ->get()
            ->map(function (Group $group) use ($user, $now): array {
                $role = (int) $group->owner_id === (int) $user->id
                    ? GroupMembership::ROLE_OWNER
                    : $group->memberships->first()?->role;
                $canManage = $group->hasModeratorAccess($user->id);
                $lastActivity = collect([
                    $group->updated_at,
                    $group->created_at,
                    $group->last_run_update_at,
                    $group->last_run_completed_at,
                ])->filter()
                    ->map(fn ($timestamp) => CarbonImmutable::parse($timestamp))
                    ->filter(fn (CarbonImmutable $timestamp) => $timestamp->lessThanOrEqualTo($now))
                    ->sortByDesc(fn (CarbonImmutable $timestamp) => $timestamp->getTimestamp())
                    ->first();
                $routeParameters = ['locale' => app()->getLocale(), 'group' => $group->slug];

                return [
                    ...$this->serializeGroup($group),
                    'rank' => match ($role) {
                        GroupMembership::ROLE_OWNER => 'owner',
                        GroupMembership::ROLE_ADMIN => 'admin',
                        GroupMembership::ROLE_MODERATOR => 'mod',
                        default => 'member',
                    },
                    'datacenter' => $group->datacenter,
                    'group_type' => $group->group_type,
                    'banner_image_url' => $group->banner_image_url,
                    'can_manage' => $canManage,
                    'last_activity_at' => $lastActivity?->toIso8601String(),
                    'href' => route('groups.dashboard', $routeParameters, false),
                    'runs_href' => route('groups.dashboard.activities.index', $routeParameters, false),
                    'settings_href' => $canManage ? route('groups.dashboard.settings', $routeParameters, false) : null,
                ];
            })
            ->sortBy([['can_manage', 'desc'], ['last_activity_at', 'desc'], ['id', 'asc']])
            ->take(3)
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function upcomingRuns(User $user): array
    {
        $activities = $this->runCardQuery($user)
            ->where('starts_at', '>=', now())
            ->whereIn('status', self::UPCOMING_STATUSES)
            ->where('is_completed', false)
            ->where(fn (Builder $query) => $query
                ->whereHas('applications', fn (Builder $applications) => $applications
                    ->where('user_id', $user->id)
                    ->whereIn('status', ActivityApplication::ACTIVE_STATUSES))
                ->orWhereHas('slots.assignedCharacter', fn (Builder $characters) => $characters
                    ->where('user_id', $user->id)))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(10)
            ->get();
        $statuses = $this->participation->statusesFor($activities, $user->id);

        return $activities->map(fn (Activity $activity): array => $this->serializeRunCard($activity, $user, $statuses[$activity->id] ?? null))->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function hostedRuns(User $user): array
    {
        $activities = $this->runCardQuery($user)
            ->where('organized_by_user_id', $user->id)
            ->whereNotIn('status', Activity::ARCHIVED_STATUSES)
            ->where('is_completed', false)
            ->where(fn (Builder $query) => $query->where('starts_at', '>=', now())
                ->orWhere('status', Activity::STATUS_ONGOING)
                ->orWhere(fn (Builder $drafts) => $drafts->where('status', Activity::STATUS_DRAFT)->whereNull('starts_at')))
            ->orderByRaw('CASE WHEN starts_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(10)
            ->get();
        $statuses = $this->participation->statusesFor($activities, $user->id);

        return $activities
            ->map(fn (Activity $activity): array => $this->serializeRunCard($activity, $user, $statuses[$activity->id] ?? null))
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function groupRuns(User $user): array
    {
        $now = CarbonImmutable::now();

        $activities = $this->runCardQuery($user)
            ->whereBetween('starts_at', [$now, $now->addDays(7)])
            ->whereIn('status', self::UPCOMING_STATUSES)
            ->where('is_completed', false)
            ->whereHas('group', fn (Builder $query) => $this->excludeBannedGroups($query, $user)
                ->where(fn (Builder $query) => $query
                    ->where('owner_id', $user->id)
                    ->orWhereHas('memberships', fn (Builder $membership) => $membership->where('user_id', $user->id))))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
        $statuses = $this->participation->statusesFor($activities, $user->id);

        return $activities->groupBy('group_id')
            ->map(function ($activities) use ($user, $statuses): array {
                $group = $activities->first()->group;

                return [
                    'group' => $this->serializeGroup($group),
                    'runs_href' => route('groups.dashboard.activities.index', [
                        'locale' => app()->getLocale(), 'group' => $group->slug,
                    ], false),
                    'runs' => $activities->map(fn (Activity $activity): array => $this->serializeRunCard($activity, $user, $statuses[$activity->id] ?? null))->all(),
                ];
            })
            ->values()
            ->all();
    }

    private function runCardQuery(User $user): Builder
    {
        return $this->runAccess->scopeVisibleTo(Activity::query(), $user->id)
            ->with([
                'group.memberships' => fn ($query) => $query->where('user_id', $user->id),
                'group.bans' => fn ($query) => $query->where('user_id', $user->id),
                'activityTypeVersion',
                'applications' => fn ($query) => $query
                    ->select('id', 'activity_id', 'user_id', 'applicant_avatar_url')
                    ->whereIn('status', ActivityApplication::ACTIVE_STATUSES)
                    ->orderBy('created_at')->orderBy('id')->limit(3),
                'applications.user:id,public_profile,public_characters',
            ])
            ->withCount(['applications' => fn (Builder $query) => $query
                ->whereIn('status', ActivityApplication::ACTIVE_STATUSES)])
            ->withExists(RunBookmarkState::existsRelations($user->id));
    }

    /** @return array<string, mixed> */
    private function serializeRunCard(Activity $activity, User $user, ?string $participationStatus): array
    {
        $group = $activity->group;
        $canViewGroupDashboard = $group->hasMember($user->id) || $group->allowsPublicDashboardAccess();
        $hasApplication = (bool) $activity->has_existing_application;
        $canApply = ! $hasApplication && $this->runAccess->canApply($activity->group, $activity, $user->id);
        $progPoint = $activity->targetProgPoint();

        return [
            ...$this->serializeRun($activity),
            'is_recurring' => $activity->activity_series_id !== null,
            'image_urls' => $activity->cardImageUrls(),
            'group' => [
                ...$this->serializeGroup($group),
                'dashboard_href' => $canViewGroupDashboard
                    ? route('groups.dashboard', ['locale' => app()->getLocale(), 'group' => $group->slug], false)
                    : null,
            ],
            'application_count' => (int) $activity->applications_count,
            // Private profiles and guests use an anonymous avatar in the card preview.
            'applicant_avatars' => $activity->applications
                ->map(fn (ActivityApplication $application): ?string => $application->user?->public_profile
                    && $application->user?->public_characters ? $application->applicant_avatar_url : null)
                ->all(),
            'is_public' => (bool) $activity->is_public,
            ...RunBookmarkState::forVisibleRun($activity, $user->id),
            'allow_guest_applications' => (bool) $activity->allow_guest_applications,
            'target_prog_point_key' => $activity->target_prog_point_key,
            'target_prog_point_label' => is_array($progPoint['label'] ?? null) ? $progPoint['label'] : null,
            'has_existing_application' => $hasApplication,
            'participation_status' => $participationStatus,
            'can_apply' => $canApply,
            'application_href' => ($canApply || $hasApplication)
                ? route('groups.activities.application', [
                    'locale' => app()->getLocale(),
                    'group' => $activity->group->slug,
                    'activity' => $activity->id,
                ], false)
                : null,
        ];
    }

    private function excludeBannedGroups(Builder $query, User $user): Builder
    {
        return $query->whereDoesntHave('bans', fn (Builder $ban) => $ban->where('user_id', $user->id));
    }

    /** @return array<string, mixed> */
    private function serializeGroup(Group $group): array
    {
        return [
            'id' => $group->id,
            'name' => $group->name,
            'slug' => $group->slug,
            'profile_picture_url' => $group->profile_picture_url,
        ];
    }

    /** @return array<string, mixed> */
    private function serializeRun(Activity $activity): array
    {
        $version = $activity->activityTypeVersion;

        return [
            'id' => $activity->id,
            'title' => $activity->title,
            'description' => $activity->description,
            'status' => $activity->status,
            'starts_at' => $activity->starts_at?->toIso8601String(),
            'duration_hours' => $activity->duration_hours,
            'datacenter' => $activity->datacenter,
            'run_style' => $activity->run_style,
            'intensity' => $activity->intensity,
            'min_item_level' => $activity->min_item_level,
            'beginner_friendly' => (bool) $activity->beginner_friendly,
            'needs_application' => (bool) $activity->needs_application,
            'group' => $this->serializeGroup($activity->group),
            'activity_type' => [
                'id' => $activity->activity_type_id,
                'version_id' => $activity->activity_type_version_id,
                'name' => $version?->name,
                'difficulty' => $version?->difficulty,
                'small_image_url' => $activity->targetProgPointBannerUrl() ?? $version?->small_image_url,
                'banner_image_url' => $activity->bannerImageUrl(),
            ],
            'href' => route('groups.activities.overview', [
                'locale' => app()->getLocale(),
                'group' => $activity->group->slug,
                'activity' => $activity->id,
            ], false),
        ];
    }
}
