<?php

namespace App\Services\SiteEvents;

use App\Models\ActivityType;
use App\Models\Group;
use App\Models\SiteEvent;
use Illuminate\Validation\ValidationException;

final class SiteEventOptions
{
    public const STATS = [
        'runs_joined' => ['player', 'character'],
        'runs_hosted' => ['group', 'player', 'character'],
        'milestone_kills' => ['character', 'player', 'group'],
        'achievement' => ['character', 'player'],
    ];

    /** Only deployed pages can be selected. Never resolve a path supplied by the editor. */
    public function pages(): array
    {
        return array_filter(config('site_events.pages', []), static fn ($page) => is_string($page)
            && preg_match('~^Events/[a-zA-Z0-9_/-]+$~D', $page)
            && is_file(app('path.resources')."/js/Pages/$page.vue"));
    }

    public function activities(?array $ids = null): array
    {
        return ActivityType::query()->where('is_active', true)
            ->when($ids !== null, fn ($query) => $query->whereKey($ids))
            ->whereNotNull('current_published_version_id')
            ->with('currentPublishedVersion:id,name,prog_points')
            ->get(['id', 'slug', 'current_published_version_id'])
            ->mapWithKeys(fn (ActivityType $type) => [$type->id => [
                'id' => $type->id,
                'name' => $type->currentPublishedVersion->name ?: ['en' => $type->slug],
                'points' => collect($type->currentPublishedVersion->prog_points ?? [])
                    ->filter(fn ($point) => filled($point['key'] ?? null))
                    ->map(fn ($point) => ['key' => $point['key'], 'label' => $point['label'] ?? []])
                    ->values()->all(),
            ]])->all();
    }

    /** Recheck stored selections at publication in case the catalogue changed. */
    public function validate(SiteEvent $event, bool $publishing): void
    {
        $errors = [];
        if (($publishing || $event->page_key) && ! isset($this->pages()[$event->page_key])) {
            $errors['page_key'] = __('site_events.errors.page');
        }
        if ($publishing && (! $event->starts_at || ! $event->ends_at)) {
            $errors['starts_at'] = __('site_events.errors.dates');
        }
        $activities = $this->activities($event->activity_type_ids);
        if (($publishing && ! $activities) || count($activities) !== count($event->activity_type_ids)) {
            $errors['activity_type_ids'] = __('site_events.errors.activities');
        }
        if ($event->group_mode === 'selected' && (($publishing && ! $event->group_ids)
            || Group::whereKey($event->group_ids)->count() !== count($event->group_ids))) {
            $errors['group_ids'] = __('site_events.errors.groups');
        }
        foreach ($event->tracking_sets as $i => $set) {
            $field = "tracking_sets.$i";
            $type = $set['activity_type_id'];
            if (! in_array($set['rank_by'], self::STATS[$set['stat']], true)) {
                $errors["$field.rank_by"] = __('site_events.errors.rank');
            }
            if ($type !== null && ! isset($activities[$type])) {
                $errors["$field.activity_type_id"] = __('site_events.errors.activity');
            }
            if ($set['stat'] === 'milestone_kills' && ! in_array($set['milestone_key'],
                array_column($activities[$type]['points'] ?? [], 'key'), true)) {
                $errors["$field.milestone_key"] = __('site_events.errors.milestone');
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
