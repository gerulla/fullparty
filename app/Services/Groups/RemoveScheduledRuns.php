<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\User;
use App\Services\Integrations\DiscordGuildRunsChangedService;
use Illuminate\Support\Facades\DB;

final class RemoveScheduledRuns
{
    public function __construct(
        private readonly ActivityCancellationService $cancellations,
        private readonly GroupActivityAuditService $audit,
        private readonly DiscordGuildRunsChangedService $discord,
    ) {}

    public function remove(Activity $activity, User $actor, bool $delete, bool $following, ?string $reason = null): void
    {
        DB::transaction(function () use ($activity, $actor, $delete, $following, $reason) {
            $series = $following ? $activity->series()->lockForUpdate()->first() : null;
            $selected = Activity::lockForUpdate()->findOrFail($activity->id);
            abort_unless($delete ? $selected->canBeDeleted() : $selected->canBeCancelled(), 403);
            $affected = Activity::whereKey($selected->id);

            if ($following) {
                abort_unless($series && $series->total_occurrences === null && $selected->starts_at?->isFuture(), 422);
                $cutoff = $selected->starts_at;
                if (! $series->stop_from || $series->stop_from->gt($cutoff)) {
                    $series->stop_from = $cutoff;
                    if ($series->next_starts_at?->gte($cutoff)) {
                        $series->next_starts_at = null;
                    }
                    $series->save();
                }
                $affected = Activity::where('activity_series_id', $series->id)
                    ->where('starts_at', '>=', $cutoff)->whereNotIn('status', Activity::ARCHIVED_STATUSES);
            }

            foreach ($affected->orderBy('id')->lockForUpdate()->get() as $run) {
                if ($delete && $run->canBeDeleted()) {
                    $this->audit->logActivityDeleted($run->group, $run, $actor);
                    $run->delete();
                    $this->discord->notifyChanged($run);
                } else {
                    $this->cancelOccurrence($run, $actor, $reason);
                }
            }
        });
    }

    public function cancelOccurrence(Activity $run, User $actor, ?string $reason = null): void
    {
        $previous = $run->status;
        $this->cancellations->cancel($run, $actor, $reason);
        $changes = ['status' => ['old' => $previous, 'new' => Activity::STATUS_CANCELLED]];
        if ($reason !== null) {
            $changes['review_reason'] = ['old' => null, 'new' => $reason];
        }
        $this->audit->logActivityUpdated($run, $actor, $changes);
    }
}
