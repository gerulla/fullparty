<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivityProgressMilestone;
use App\Models\ActivityTypeVersion;
use App\Models\User;
use App\Services\Characters\ParticipationVerification;
use App\Services\Integrations\DiscordGuildRunsChangedService;
use App\Services\Notifications\RunNotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivityCompletionService
{
    public const ENTRY_MODE_MANUAL = 'manual';

    public const ENTRY_MODE_FFLOGS = 'fflogs';

    public function __construct(
        private readonly DiscordGuildRunsChangedService $discordRunsChanged,
        private readonly ActivityGroupFollowUpService $groupFollowUps,
        private readonly ParticipationVerification $verification,
        private readonly GroupActivityAuditService $activityAuditService,
        private readonly RunNotificationService $runNotificationService,
        private readonly ActivitySlotAttendanceService $attendance,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function complete(Activity $activity, array $payload, int $recordedByUserId): array
    {
        return DB::transaction(function () use ($activity, $payload, $recordedByUserId): array {
            // Share the roster lock so attendance cannot change halfway through completion.
            $current = Activity::query()->lockForUpdate()->findOrFail($activity->id);
            if ($current->status === Activity::STATUS_COMPLETE) {
                return [];
            }

            return $this->recordCompletion($current, $payload, $recordedByUserId);
        });
    }

    /** @param array<string, mixed> $payload */
    public function completeAndNotify(Activity $activity, array $payload, User $actor): void
    {
        DB::transaction(function () use ($activity, $payload, $actor): void {
            $current = Activity::query()->lockForUpdate()->findOrFail($activity->id);
            if ($current->status === Activity::STATUS_COMPLETE) {
                return;
            }
            abort_unless($current->canBeCompleted(), 403);
            if (! $current->isExternal() && ($payload['attendance_reviewed'] ?? false) && $this->attendance->unconfirmedRoster($current)->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'attendance' => __('groups.activities.management.complete_activity_modal.attendance.changed'),
                ]);
            }

            $changes = $this->recordCompletion($current, $payload, $actor->id);
            $completed = $current->fresh(['group', 'applications.user', 'applications.selectedCharacter']);
            $this->activityAuditService->logActivityUpdated($completed, $actor, $changes);
            $this->runNotificationService->notifyCompleted($completed, $actor);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function recordCompletion(Activity $activity, array $payload, int $recordedByUserId): array
    {
        $activity->loadMissing(['activityTypeVersion', 'progressMilestones']);

        $milestones = $this->completionMilestones($activity);
        $supportsFflogs = $this->supportsFflogsCompletion($activity->activityTypeVersion);

        if ($milestones->isEmpty()) {
            return DB::transaction(function () use ($activity, $payload, $recordedByUserId) {
                $previousStatus = $activity->status;
                $previousProgressNotes = $activity->progress_notes;

                $activity->update([
                    'status' => Activity::STATUS_COMPLETE,
                    'progress_entry_mode' => null,
                    'progress_link_url' => null,
                    'progress_notes' => blank($payload['progress_notes'] ?? null) ? null : $payload['progress_notes'],
                    'furthest_progress_key' => null,
                    'furthest_progress_percent' => null,
                    'is_completed' => true,
                    'completed_at' => now(),
                    'progress_recorded_by_user_id' => $recordedByUserId,
                    'progress_recorded_at' => now(),
                ]);

                $this->finalizeParticipation($activity, $recordedByUserId);
                $this->discordRunsChanged->notifyChanged($activity);

                return [
                    'status' => [
                        'old' => $previousStatus,
                        'new' => Activity::STATUS_COMPLETE,
                    ],
                    'progress_notes' => [
                        'old' => $previousProgressNotes,
                        'new' => blank($payload['progress_notes'] ?? null) ? null : $payload['progress_notes'],
                    ],
                ];
            });
        }

        $entryMode = (string) ($payload['progress_entry_mode'] ?? self::ENTRY_MODE_MANUAL);

        if (! in_array($entryMode, [self::ENTRY_MODE_MANUAL, self::ENTRY_MODE_FFLOGS], true)) {
            throw ValidationException::withMessages([
                'progress_entry_mode' => __('errors.progress_mode_invalid'),
            ]);
        }

        if ($entryMode === self::ENTRY_MODE_FFLOGS && ! $supportsFflogs) {
            throw ValidationException::withMessages([
                'progress_entry_mode' => __('errors.ff_logs_progress_is_not_supported_for_this_activity_type'),
            ]);
        }

        if ($entryMode === self::ENTRY_MODE_FFLOGS && blank($payload['progress_link_url'] ?? null)) {
            throw ValidationException::withMessages([
                'progress_link_url' => __('errors.an_ff_logs_link_is_required_for_ff_logs_completion'),
            ]);
        }

        $normalizedMilestones = $this->normalizeMilestonePayload(
            $payload['milestones'] ?? [],
            $milestones
        );

        $furthestProgressKey = $this->normalizeFurthestProgressKey(
            $payload['furthest_progress_key'] ?? null,
            $activity->activityTypeVersion
        );

        return DB::transaction(function () use (
            $activity,
            $entryMode,
            $payload,
            $normalizedMilestones,
            $milestones,
            $furthestProgressKey,
            $recordedByUserId,
        ) {
            $previousStatus = $activity->status;
            $previousProgressEntryMode = $activity->progress_entry_mode;
            $previousProgressLinkUrl = $activity->progress_link_url;
            $previousProgressNotes = $activity->progress_notes;
            $previousFurthestProgressKey = $activity->furthest_progress_key;

            foreach ($milestones as $index => $milestone) {
                $values = $normalizedMilestones->get($milestone->milestone_key, [
                    'kills' => 0,
                    'best_progress_percent' => 0,
                ]);

                $milestone->fill([
                    'sort_order' => $index + 1,
                    'kills' => $values['kills'],
                    'best_progress_percent' => $values['best_progress_percent'],
                    'source' => $entryMode,
                    'notes' => null,
                ])->save();
            }

            $activity->update([
                'status' => Activity::STATUS_COMPLETE,
                'progress_entry_mode' => $entryMode,
                'progress_link_url' => blank($payload['progress_link_url'] ?? null) ? null : $payload['progress_link_url'],
                'progress_notes' => blank($payload['progress_notes'] ?? null) ? null : $payload['progress_notes'],
                'furthest_progress_key' => $furthestProgressKey,
                'furthest_progress_percent' => $this->resolveFurthestProgressPercent($milestones, $furthestProgressKey),
                'is_completed' => true,
                'completed_at' => now(),
                'progress_recorded_by_user_id' => $recordedByUserId,
                'progress_recorded_at' => now(),
            ]);

            $this->finalizeParticipation($activity, $recordedByUserId);
            $this->discordRunsChanged->notifyChanged($activity);

            return [
                'status' => [
                    'old' => $previousStatus,
                    'new' => Activity::STATUS_COMPLETE,
                ],
                'progress_entry_mode' => [
                    'old' => $previousProgressEntryMode,
                    'new' => $entryMode,
                ],
                'progress_link_url' => [
                    'old' => $previousProgressLinkUrl,
                    'new' => blank($payload['progress_link_url'] ?? null) ? null : $payload['progress_link_url'],
                ],
                'progress_notes' => [
                    'old' => $previousProgressNotes,
                    'new' => blank($payload['progress_notes'] ?? null) ? null : $payload['progress_notes'],
                ],
                'furthest_progress_key' => [
                    'old' => $previousFurthestProgressKey,
                    'new' => $furthestProgressKey,
                ],
                'progress_milestones' => $normalizedMilestones->values()->all(),
            ];
        });
    }

    private function finalizeParticipation(Activity $activity, int $actorId): void
    {
        if (! $activity->isExternal()) {
            $this->verification->complete($activity);
            $this->groupFollowUps->prepare($activity, $actorId);
        }
    }

    /** @return Collection<int, ActivityProgressMilestone> */
    private function completionMilestones(Activity $activity): Collection
    {
        $existing = $activity->progressMilestones->keyBy('milestone_key');
        $ordered = collect();

        foreach ($activity->activityTypeVersion?->prog_points ?? [] as $point) {
            $key = (string) ($point['key'] ?? '');
            if ($key === '' || $ordered->has($key)) {
                continue;
            }

            // Some points, such as Bridges, have no encounter milestone when the run is created.
            $ordered->put($key, $existing->pull($key) ?? $activity->progressMilestones()->make([
                'milestone_key' => $key,
                'milestone_label' => is_array($point['label'] ?? null) ? $point['label'] : ['en' => $key],
            ]));
        }

        return $ordered->union($existing)->values();
    }

    public function supportsFflogsCompletion(?ActivityTypeVersion $activityTypeVersion): bool
    {
        if ((int) ($activityTypeVersion?->fflogs_zone_id ?? 0) <= 0) {
            return false;
        }

        return collect($activityTypeVersion?->progress_schema['milestones'] ?? [])
            ->contains(fn (array $milestone) => filled($milestone['fflogs_matcher']['encounter_id'] ?? null));
    }

    /**
     * @param  Collection<int, ActivityProgressMilestone>  $activityMilestones
     * @return Collection<string, array{milestone_key: string, kills: int, best_progress_percent: float}>
     */
    private function normalizeMilestonePayload(mixed $milestones, Collection $activityMilestones): Collection
    {
        if (! is_array($milestones)) {
            throw ValidationException::withMessages([
                'milestones' => __('errors.milestones_array'),
            ]);
        }

        $knownKeys = $activityMilestones
            ->pluck('milestone_key')
            ->map(fn ($key) => (string) $key)
            ->all();

        return collect($milestones)
            ->mapWithKeys(function ($entry, $key) use ($knownKeys) {
                if (! is_array($entry)) {
                    throw ValidationException::withMessages([
                        'milestones' => __('errors.milestone_object'),
                    ]);
                }

                $milestoneKey = is_string($key)
                    ? $key
                    : (string) (($entry['milestone_key'] ?? ''));

                if (! in_array($milestoneKey, $knownKeys, true)) {
                    throw ValidationException::withMessages([
                        'milestones' => sprintf(__('errors.unknown_milestone_key_s'), $milestoneKey),
                    ]);
                }

                $kills = max(0, (int) ($entry['kills'] ?? 0));
                $bestProgressPercent = round(min(100, max(0, (float) ($entry['best_progress_percent'] ?? 0))), 2);

                return [
                    $milestoneKey => [
                        'milestone_key' => $milestoneKey,
                        'kills' => $kills,
                        'best_progress_percent' => $bestProgressPercent,
                    ],
                ];
            });
    }

    private function normalizeFurthestProgressKey(mixed $key, ?ActivityTypeVersion $activityTypeVersion): ?string
    {
        if (blank($key)) {
            return null;
        }

        $normalizedKey = (string) $key;
        $availableKeys = collect($activityTypeVersion?->prog_points ?? [])
            ->pluck('key')
            ->filter()
            ->map(fn ($value) => (string) $value)
            ->all();

        if ($availableKeys !== [] && ! in_array($normalizedKey, $availableKeys, true)) {
            throw ValidationException::withMessages([
                'furthest_progress_key' => __('errors.furthest_progress_invalid'),
            ]);
        }

        return $normalizedKey;
    }

    /**
     * @param  Collection<int, ActivityProgressMilestone>  $milestones
     */
    private function resolveFurthestProgressPercent(Collection $milestones, ?string $furthestProgressKey): ?float
    {
        if (blank($furthestProgressKey)) {
            return null;
        }

        $furthestMilestone = $milestones
            ->firstWhere('milestone_key', $furthestProgressKey);

        if (! $furthestMilestone instanceof ActivityProgressMilestone) {
            return null;
        }

        if ($furthestMilestone->best_progress_percent !== null) {
            return round((float) $furthestMilestone->best_progress_percent, 2);
        }

        return $furthestMilestone->kills > 0 ? 100.0 : null;
    }
}
