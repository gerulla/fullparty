<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivitySeries;
use App\Models\ActivityTypeVersion;
use App\Models\Group;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class RecurringRunSchedule
{
    public const FREQUENCIES = ['daily', 'weekly', 'fortnightly', 'monthly'];

    public const OCCURRENCES_AHEAD = 8;

    public const MAX_FIXED_OCCURRENCES = 16;

    public static function dateAfter(CarbonImmutable $anchor, string $frequency, int $intervals): CarbonImmutable
    {
        return match ($frequency) {
            'daily' => $anchor->addDays($intervals),
            'weekly' => $anchor->addWeeks($intervals),
            'fortnightly' => $anchor->addWeeks(2 * $intervals),
            'monthly' => $anchor->addMonthsNoOverflow($intervals),
        };
    }

    public function __construct(
        private readonly ActivityCreationService $runs,
        private readonly ScheduleActivity $scheduling,
        private readonly RunJoiningInstructions $joining,
    ) {}

    public function create(Group $group, ActivityTypeVersion $version, User $creator, array $settings, ?string $frequency, ?int $count, string $timezone, ?int $scheduledAhead = null, bool $autoSchedule = false, bool $saveJoiningDefaults = false): void
    {
        DB::transaction(function () use ($group, $version, $creator, $settings, $frequency, $count, $timezone, $scheduledAhead, $autoSchedule, $saveJoiningDefaults) {
            if ($saveJoiningDefaults) {
                $this->joining->saveDefaults($group, $creator, $settings['joining_instructions']);
            }
            if ($frequency === null) {
                $this->runs->create($group, $version, $settings, $creator);

                return;
            }
            $first = $settings['starts_at'];
            $series = ActivitySeries::create([
                'group_id' => $group->id,
                'activity_type_version_id' => $version->id,
                'created_by_user_id' => $creator->id,
                'organized_by_user_id' => $settings['organized_by_user_id'],
                'organized_by_character_id' => $settings['organized_by_character_id'],
                'run_settings' => Arr::except($settings, ['starts_at', 'organized_by_user_id', 'organized_by_character_id']),
                'timezone' => $timezone,
                'first_starts_at' => $first,
                'next_starts_at' => $first,
                'frequency' => $frequency,
                'total_occurrences' => $count,
                'scheduled_ahead' => $scheduledAhead,
                'auto_schedule' => $autoSchedule,
                'generated_count' => 0,
            ]);
            $series->setRelation('group', $group)->setRelation('version', $version)->setRelation('creator', $creator);
            $this->applyWindow($series, CarbonImmutable::now('UTC'));
        });
    }

    public function extend(int $seriesId, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($seriesId, $now) {
            $series = ActivitySeries::lockForUpdate()->find($seriesId);
            if ($series) {
                $this->applyWindow($series, $now);
            }
        });
    }

    public function applyWindow(ActivitySeries $series, CarbonImmutable $now, ?int $window = null, ?User $actor = null): void
    {
        $initial = $series->generated_count === 0;
        $future = $series->activities()->where('starts_at', '>', $now)
            ->whereNotIn('status', Activity::ARCHIVED_STATUSES)
            ->orderBy('occurrence_number')->lockForUpdate()->get(['id', 'status', 'starts_at', 'occurrence_number']);
        // Existing long, fixed series keep their rolling calendar until their original end.
        $window ??= $initial ? ($series->total_occurrences ?? self::OCCURRENCES_AHEAD) : self::OCCURRENCES_AHEAD;
        $dates = $this->nextDates($series, max(0, $window - $future->count()), $now);
        $scheduleNumbers = [];
        if ($series->scheduled_ahead > 0 && ($initial || $actor !== null || $series->auto_schedule)) {
            $drafts = $future->where('status', Activity::STATUS_DRAFT);
            $alreadyOpen = $future->count() - $drafts->count();
            // A moderator may move a draft beyond the next generated date. Rank both by actual start time.
            $scheduleNumbers = $drafts->pluck('starts_at', 'occurrence_number')->union($dates)
                ->sort()->take(max(0, $series->scheduled_ahead - $alreadyOpen))->keys()->all();
            foreach ($drafts->whereIn('occurrence_number', $scheduleNumbers) as $draft) {
                $this->scheduling->schedule($draft, $actor);
            }
        }

        foreach ($dates as $number => $date) {
            $status = $series->scheduled_ahead === null ? $series->run_settings['status']
                : (in_array($number, $scheduleNumbers, true) ? Activity::STATUS_SCHEDULED : Activity::STATUS_DRAFT);
            $this->runs->create($series->group, $series->version, [
                ...$series->run_settings,
                'status' => $status,
                'organized_by_user_id' => $series->organized_by_user_id,
                'organized_by_character_id' => $series->organized_by_character_id,
                'starts_at' => $date,
                'activity_series_id' => $series->id,
                'occurrence_number' => $number,
            ], $actor ?? $series->creator);
        }
        if ($series->isDirty()) {
            $series->save();
        }
    }

    /** @return array<int, CarbonImmutable> Future starts keyed by their occurrence number. */
    private function nextDates(ActivitySeries $series, int $limit, CarbonImmutable $now): array
    {
        $dates = [];
        $anchor = $series->first_starts_at->setTimezone($series->timezone);
        while (count($dates) < $limit && $series->next_starts_at !== null) {
            $number = $series->generated_count + 1;
            if ($number === 1 || $series->next_starts_at->gt($now)) {
                $dates[$number] = $series->next_starts_at;
            }

            // Anchor every date to the original local time and day, even after a short month or DST gap.
            $next = self::dateAfter($anchor, $series->frequency, $number)->utc();
            $series->generated_count = $number;
            $series->next_starts_at = $number === $series->total_occurrences || ($series->stop_from && $next->gte($series->stop_from))
                ? null : $next;
        }

        return $dates;
    }
}
