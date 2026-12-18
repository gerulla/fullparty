<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Group;
use App\Services\Runs\RunSearchActivityRanking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\Paginator;

final class RunCreationCatalog
{
    private const PAGE_SIZE = 9;

    public function __construct(private readonly RunSearchActivityRanking $ranking) {}

    public function suggested(Group $group): Collection
    {
        $played = $group->activities()
            ->where('status', Activity::STATUS_COMPLETE)
            ->where('starts_at', '<=', now())
            ->groupBy('activity_type_id')
            ->selectRaw('activity_type_id, COUNT(*) AS plays, MAX(starts_at) AS last_played');

        $suggested = $this->available()
            ->joinSub($played, 'history', 'history.activity_type_id', '=', 'activity_types.id')
            ->orderByDesc('history.plays')->orderByDesc('history.last_played')->orderBy('slug')
            ->limit(self::PAGE_SIZE)->get();

        $remaining = self::PAGE_SIZE - $suggested->count();
        if ($remaining === 0) {
            return $suggested;
        }

        $popular = $this->available()->whereIntegerNotInRaw('activity_types.id', $suggested->modelKeys());
        $weights = [];
        foreach ($this->ranking->popularityCounts() as $id => $plays) {
            $weights[] = sprintf('WHEN %d THEN %d', $id, $plays);
        }
        if ($weights) {
            $popular->orderByRaw('CASE activity_types.id '.implode(' ', $weights).' ELSE 0 END DESC');
        }

        return $suggested->concat($this->alphabetical($popular)->limit($remaining)->get());
    }

    public function search(string $term, ?string $difficulty, int $page): Paginator
    {
        $query = $this->available();
        $locale = app()->getLocale();
        foreach (preg_split('/\s+/u', trim($term), flags: PREG_SPLIT_NO_EMPTY) as $word) {
            $pattern = '%'.$word.'%';
            $query->where(fn (Builder $names) => $names->whereLike('slug', $pattern)
                ->orWhereLike("draft_name->{$locale}", $pattern)
                ->orWhereLike('draft_name->en', $pattern));
        }

        $query->when($difficulty, fn (Builder $types) => $types
            ->whereHas('currentPublishedVersion', fn (Builder $version) => $version->where('difficulty', $difficulty)));

        return $this->alphabetical($query)->simplePaginate(self::PAGE_SIZE, page: $page);
    }

    private function alphabetical(Builder $query): Builder
    {
        $grammar = $query->getQuery()->getGrammar();
        $name = $grammar->wrap('draft_name->'.app()->getLocale());
        $fallback = $grammar->wrap('draft_name->'.config('app.fallback_locale', 'en'));

        return $query->orderByRaw("LOWER(COALESCE(NULLIF($name, ''), NULLIF($fallback, ''), slug))")
            ->orderBy('slug');
    }

    private function available(): Builder
    {
        return ActivityType::query()
            ->select('activity_types.id', 'slug', 'draft_name', 'current_published_version_id')
            ->where('is_active', true)->whereNotNull('current_published_version_id')
            ->with('currentPublishedVersion:id,small_image_url,banner_image_url,difficulty,default_min_item_level,layout_schema,prog_points');
    }
}
