<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivitySeries;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageRecurringRuns
{
    public function __construct(
        private readonly RecurringRunSchedule $schedule,
        private readonly RemoveScheduledRuns $removal,
        private readonly GroupActivityAuditService $audit,
    ) {}

    public function options(Activity $activity): array
    {
        $series = $this->series($activity);
        $now = CarbonImmutable::now('UTC');

        return $this->snapshot($series, $this->future($series, $now), $now);
    }

    public function update(Activity $activity, User $actor, array $settings): void
    {
        DB::transaction(function () use ($activity, $actor, $settings) {
            $series = $this->series($activity, lock: true);
            $activity = Activity::lockForUpdate()->findOrFail($activity->id);
            abort_if($activity->isArchived(), 409);
            $now = CarbonImmutable::now('UTC');
            $future = $this->future($series, $now, lock: true);
            $before = $this->snapshot($series, $future, $now);
            abort_unless(hash_equals($before['revision'], $settings['revision']), 409);

            $stop = $settings['mode'] === 'stop';
            $remaining = match ($settings['mode']) {
                'stop' => 0,
                'count' => (int) $settings['remaining'],
                default => null,
            };
            $window = $remaining ?? RecurringRunSchedule::OCCURRENCES_AHEAD;
            $ahead = $stop ? 0 : (int) $settings['scheduled_ahead'];
            if ($ahead > $window) {
                throw ValidationException::withMessages(['scheduled_ahead' => __('run_operations.ahead_limit')]);
            }

            // Keep the nearest dates by actual start time, including manually moved runs.
            if ($remaining !== null) {
                foreach ($future->slice($remaining) as $excess) {
                    $this->removal->cancelOccurrence($excess, $actor);
                }
            }

            // Never reuse an occurrence number or recreate an individually cancelled date.
            $nextNumber = $this->nextFutureNumber($series, $now);
            $additional = max(0, ($remaining ?? 0) - $future->count());
            $series->generated_count = $nextNumber - 1;
            $series->total_occurrences = $remaining === null ? null : $series->generated_count + $additional;
            $series->scheduled_ahead = $ahead;
            $series->auto_schedule = ! $stop && $ahead > 0 && $settings['auto_schedule'];
            $series->stop_from = $stop ? $now : null;
            $series->next_starts_at = $remaining === null || $additional > 0 ? $this->date($series, $nextNumber) : null;
            $series->save();

            if (! $stop) {
                $this->schedule->applyWindow($series, $now, $window, $actor);
            }
            $this->audit->logActivityUpdated($activity, $actor, ['recurrence' => [
                'old' => collect($before)->only(['mode', 'remaining', 'scheduled_ahead', 'auto_schedule'])->all(),
                'new' => ['mode' => $settings['mode'], 'remaining' => $remaining, 'scheduled_ahead' => $ahead, 'auto_schedule' => $series->auto_schedule],
            ]]);
        });
    }

    private function series(Activity $activity, bool $lock = false): ActivitySeries
    {
        abort_if($activity->isArchived(), 404);

        return $activity->series()->where('group_id', $activity->group_id)->whereNull('stop_from')
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    private function future(ActivitySeries $series, CarbonImmutable $now, bool $lock = false): Collection
    {
        return $series->activities()->where('starts_at', '>', $now)->whereNotIn('status', Activity::ARCHIVED_STATUSES)
            ->orderBy('starts_at')->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
    }

    private function date(ActivitySeries $series, int $number): CarbonImmutable
    {
        return RecurringRunSchedule::dateAfter($series->first_starts_at->setTimezone($series->timezone), $series->frequency, $number - 1)->utc();
    }

    private function nextFutureNumber(ActivitySeries $series, CarbonImmutable $now): int
    {
        $number = $series->generated_count + 1;
        while ($this->date($series, $number)->lte($now)) {
            $number++;
        }

        return $number;
    }

    private function snapshot(ActivitySeries $series, Collection $future, CarbonImmutable $now): array
    {
        $remaining = $series->total_occurrences === null ? null : $future->count()
            + max(0, $series->total_occurrences - $this->nextFutureNumber($series, $now) + 1);
        $limit = $remaining ?? RecurringRunSchedule::OCCURRENCES_AHEAD;
        $settings = [
            'mode' => $remaining === null ? 'ongoing' : 'count',
            'remaining' => $remaining,
            'future_count' => $future->count(),
            'scheduled_ahead' => min($limit, $series->scheduled_ahead ?? ($series->run_settings['status'] === Activity::STATUS_SCHEDULED ? $limit : 0)),
            'auto_schedule' => $series->auto_schedule,
            'frequency' => $series->frequency,
            'max_fixed' => RecurringRunSchedule::MAX_FIXED_OCCURRENCES,
            'rolling_window' => RecurringRunSchedule::OCCURRENCES_AHEAD,
        ];
        $settings['revision'] = hash('sha256', json_encode([$settings, $future->pluck('status', 'id'), $series->generated_count], JSON_THROW_ON_ERROR));

        return $settings;
    }
}
