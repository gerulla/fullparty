<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\ActivitySeries;
use App\Services\Groups\RecurringRunSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ExtendRecurringRunSchedules extends Command
{
    protected $signature = 'runs:extend-recurring-schedules';

    protected $description = 'Extend recurring calendars and schedule the next eligible drafts';

    public function handle(RecurringRunSchedule $schedule): int
    {
        $failed = false;
        $now = CarbonImmutable::now('UTC');
        $seriesIds = ActivitySeries::where(function (Builder $query) use ($now) {
            $query->whereNotNull('next_starts_at')
                ->orWhere(fn (Builder $pending) => $pending->where('auto_schedule', true)
                    ->whereHas('activities', fn (Builder $runs) => $runs->where('status', Activity::STATUS_DRAFT)->where('starts_at', '>', $now)));
        })->select('id');
        foreach ($seriesIds->lazyById() as $series) {
            try {
                $schedule->extend($series->id, $now);
            } catch (Throwable $exception) {
                report($exception);
                $this->error("Could not extend run series {$series->id}: {$exception->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
