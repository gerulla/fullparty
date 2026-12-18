<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\FeaturedGroup;
use App\Models\Group;
use App\Services\Runs\RunAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class FeaturedGroupService
{
    private const CACHE_KEY = 'groups:featured:v3';

    private const FEATURED_LIMIT = 8;

    private const FALLBACK_CANDIDATE_LIMIT = 64;

    public function __construct(
        private readonly GroupRecentActivityService $recentActivity,
        private readonly RunAccessService $runAccess,
    ) {}

    /**
     * @return Collection<int, Group>
     */
    public function groups(): Collection
    {
        $ids = $this->featuredGroupIds();

        if ($ids === []) {
            return collect();
        }

        return Group::query()
            ->whereIn('id', $ids)
            ->withCount('memberships')
            ->get()
            ->sortBy(fn (Group $group): int => array_search($group->id, $ids, true))
            ->values();
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function isFeatureable(Group $group): bool
    {
        return $this->eligibleGroupsQuery()->whereKey($group->id)->exists();
    }

    /**
     * @return Builder<Group>
     */
    public function eligibleGroupsQuery(): Builder
    {
        return Group::query()
            ->visible()
            ->whereNotNull('description')
            ->whereRaw("TRIM(description) <> ''")
            ->whereNotNull('banner_image_url')
            ->whereRaw("TRIM(banner_image_url) <> ''")
            ->where($this->recentActivity->timestampQuery(null), '>=', now()->subMonths(6));
    }

    /**
     * @return array<int, int>
     */
    private function featuredGroupIds(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function (): array {
            $curatedGroups = $this->curatedGroups();
            $fallbackGroups = $this->fallbackGroups($curatedGroups->pluck('id')->all());

            return $curatedGroups
                ->concat($this->applyFallbackDiversity($fallbackGroups, self::FEATURED_LIMIT - $curatedGroups->count()))
                ->take(self::FEATURED_LIMIT)
                ->pluck('id')
                ->values()
                ->all();
        });
    }

    /**
     * @return Collection<int, Group>
     */
    private function curatedGroups(): Collection
    {
        $groupIds = FeaturedGroup::query()
            ->active()
            ->whereHas('group', fn (Builder $query) => $this->applyEligibility($query))
            ->orderByDesc('priority')
            ->orderBy('id')
            ->limit(self::FEATURED_LIMIT)
            ->pluck('group_id')
            ->all();

        if ($groupIds === []) {
            return collect();
        }

        return Group::query()
            ->whereIn('id', $groupIds)
            ->withCount([
                'memberships',
                'activities as upcoming_public_activity_count' => fn (Builder $query) => $this->upcomingPublicActivityFilter($query),
                'activities as recent_public_activity_count' => fn (Builder $query) => $this->recentPublicActivityFilter($query),
            ])
            ->get()
            ->sortBy(fn (Group $group): int => array_search($group->id, $groupIds, true))
            ->values();
    }

    /**
     * @param  array<int, int>  $excludedGroupIds
     * @return Collection<int, Group>
     */
    private function fallbackGroups(array $excludedGroupIds): Collection
    {
        return $this->recentActivity->withLastActivity($this->eligibleGroupsQuery(), null)
            ->when($excludedGroupIds !== [], fn (Builder $query) => $query->whereNotIn('groups.id', $excludedGroupIds))
            ->withCount([
                'memberships',
                'activities as upcoming_public_activity_count' => fn (Builder $query) => $this->upcomingPublicActivityFilter($query),
                'activities as recent_public_activity_count' => fn (Builder $query) => $this->recentPublicActivityFilter($query),
            ])
            ->orderByDesc('last_activity_at')->orderBy('groups.id')
            ->limit(self::FALLBACK_CANDIDATE_LIMIT)
            ->get()
            ->sortByDesc(fn (Group $group): int => $this->fallbackScore($group))
            ->values();
    }

    private function applyEligibility(Builder $query): void
    {
        $eligibleQuery = $this->eligibleGroupsQuery();

        $query->whereIn('groups.id', $eligibleQuery->select('groups.id'));
    }

    private function upcomingPublicActivityFilter(Builder $query): void
    {
        $this->runAccess->scopeVisibleTo($query, null)
            ->where('starts_at', '>=', now())
            ->whereNotIn('status', [
                Activity::STATUS_DRAFT,
                Activity::STATUS_CANCELLED,
                Activity::STATUS_COMPLETE,
            ]);
    }

    private function recentPublicActivityFilter(Builder $query): void
    {
        $window = [now()->subDays(60), now()];
        $this->runAccess->scopeVisibleTo($query, null)
            ->where(function (Builder $runs) use ($window): void {
                $runs->whereBetween('created_at', $window)
                    ->orWhereBetween('updated_at', $window)
                    ->orWhereBetween('starts_at', $window)
                    ->orWhere(fn (Builder $completed) => $completed->where('status', Activity::STATUS_COMPLETE)
                        ->whereBetween('completed_at', $window));
            });
    }

    private function fallbackScore(Group $group): int
    {
        $recencyBonus = $group->last_activity_at?->gte(now()->subDays(30)) ? 20 : 0;

        return ((int) ($group->upcoming_public_activity_count ?? 0) * 100)
            + ((int) ($group->recent_public_activity_count ?? 0) * 25)
            + min((int) ($group->memberships_count ?? 0), 50)
            + $recencyBonus;
    }

    /**
     * @param  Collection<int, Group>  $groups
     * @return Collection<int, Group>
     */
    private function applyFallbackDiversity(Collection $groups, int $limit): Collection
    {
        if ($limit <= 0) {
            return collect();
        }

        $selected = collect();
        $datacenterCounts = [];
        $languageCounts = [];
        $focusCounts = [];

        foreach ($groups as $group) {
            if ($selected->count() >= $limit) {
                break;
            }

            $datacenter = (string) ($group->datacenter ?? '');
            $languages = array_values(array_filter($group->preferred_languages ?? []));
            $focuses = array_values(array_filter($group->primary_focuses ?? []));

            $wouldOverRepeat =
                ($datacenter !== '' && ($datacenterCounts[$datacenter] ?? 0) >= 3)
                || collect($languages)->contains(fn (string $language): bool => ($languageCounts[$language] ?? 0) >= 3)
                || collect($focuses)->contains(fn (string $focus): bool => ($focusCounts[$focus] ?? 0) >= 3);

            if ($wouldOverRepeat) {
                continue;
            }

            $selected->push($group);

            if ($datacenter !== '') {
                $datacenterCounts[$datacenter] = ($datacenterCounts[$datacenter] ?? 0) + 1;
            }

            foreach ($languages as $language) {
                $languageCounts[$language] = ($languageCounts[$language] ?? 0) + 1;
            }

            foreach ($focuses as $focus) {
                $focusCounts[$focus] = ($focusCounts[$focus] ?? 0) + 1;
            }
        }

        if ($selected->count() >= $limit) {
            return $selected;
        }

        return $selected
            ->concat($groups->reject(fn (Group $group): bool => $selected->contains('id', $group->id)))
            ->take($limit)
            ->values();
    }
}
