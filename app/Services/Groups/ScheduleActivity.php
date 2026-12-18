<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\User;
use App\Services\Integrations\DiscordGuildRunsChangedService;
use App\Services\Notifications\GroupUpdateNotificationService;
use Illuminate\Support\Facades\DB;

final class ScheduleActivity
{
    public function __construct(
        private readonly GroupActivityAuditService $audit,
        private readonly GroupUpdateNotificationService $notifications,
        private readonly DiscordGuildRunsChangedService $discord,
    ) {}

    public function schedule(Activity $activity, ?User $actor): void
    {
        DB::transaction(function () use ($activity, $actor) {
            $run = Activity::lockForUpdate()->findOrFail($activity->id);
            abort_unless($run->canBeScheduled(), 403);

            $run->update(['status' => Activity::STATUS_SCHEDULED]);
            $this->audit->logActivityUpdated($run, $actor, [
                'status' => ['old' => Activity::STATUS_DRAFT, 'new' => Activity::STATUS_SCHEDULED],
            ]);
            DB::afterCommit(function () use ($run, $actor) {
                $this->discord->notifyChanged($run);
                $this->notifications->notifyRunScheduled($run, $actor);
            });
        });
    }
}
