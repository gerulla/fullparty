<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Policies\GroupResourcePolicy;
use App\Services\Runs\RunAccessService;
use App\Support\Audit\AuditScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class GroupRecentActivityService
{
    public function __construct(
        private readonly RunAccessService $runAccess,
        private readonly GroupResourcePolicy $resourceAccess,
    ) {}

    public function forGroup(Group $group, ?int $viewerId = null): ?Carbon
    {
        return $this->withLastActivity(Group::query()->whereKey($group->id), $viewerId)->value('last_activity_at');
    }

    public function withLastActivity(Builder $groups, ?int $viewerId): Builder
    {
        return $groups->addSelect(['last_activity_at' => $this->timestampQuery($viewerId)])
            ->withCasts(['last_activity_at' => 'datetime']);
    }

    /** A scalar timestamp for the outer groups row, usable for sorting or filtering before pagination. */
    public function timestampQuery(?int $viewerId): QueryBuilder
    {
        $now = now();
        $events = DB::query()->select('groups.created_at as occurred_at')
            ->unionAll(DB::query()->select('groups.updated_at'))
            ->unionAll(GroupMembership::query()->select('joined_at')
                ->whereColumn('group_id', 'groups.id')->toBase())
            // Leaving deletes the membership. An actual join still happened.
            ->unionAll(AuditLog::query()->select('created_at')
                ->where('scope_type', AuditScope::GROUP)->whereColumn('scope_id', 'groups.id')
                ->whereIn('action', ['group.member.joined', 'group.member.joined_via_invite'])->toBase());

        $runs = $this->runAccess->scopeVisibleTo(Activity::query(), $viewerId)
            ->whereColumn('activities.group_id', 'groups.id');
        $events->unionAll((clone $runs)->select('activities.created_at')->toBase())
            ->unionAll((clone $runs)->select('activities.updated_at')->toBase())
            ->unionAll($runs->where('activities.status', Activity::STATUS_COMPLETE)->select('activities.completed_at')->toBase())
            ->unionAll($this->resourceAccess->readablePublications($viewerId)
                ->whereColumn('group_resources.group_id', 'groups.id')
                // Every group gets an empty Home document automatically, including backfilled groups.
                ->where(fn (Builder $resources) => $resources->where('is_home', false)
                    ->orWhereExists(fn (QueryBuilder $history) => $history->selectRaw('1')->from('group_resource_publications')
                        ->whereColumn('revision_id', 'group_resources.published_revision_id')))
                ->select('group_resources.published_at')->toBase());

        // Bound each candidate before taking the maximum. A bad future timestamp
        // must not mask an earlier valid event, even on the same row.
        return DB::query()->fromSub($events, 'group_events')
            ->where('occurred_at', '<=', $now)->selectRaw('MAX(occurred_at)');
    }

    public function runsPerWeek(Group $group, ?int $viewerId = null): float
    {
        $now = now();
        $count = $this->runAccess->scopeVisibleTo(Activity::query(), $viewerId)
            ->where('group_id', $group->id)
            ->whereNotIn('status', [Activity::STATUS_DRAFT, Activity::STATUS_CANCELLED])
            ->whereBetween('starts_at', [$now->copy()->subWeeks(4), $now])
            ->count();

        return round($count / 4, 1);
    }
}
