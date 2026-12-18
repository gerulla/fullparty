<?php

namespace App\Services\Characters;

use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\Character;
use App\Models\CharacterRunVerification;
use App\Models\User;
use App\Services\Groups\ActivitySlotKind;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ParticipationVerification
{
    public function __construct(private readonly ActivitySlotKind $slots) {}

    /** Called within the roster transaction. Freeze the account and independent confirmation at attendance time. */
    public function attendance(ActivitySlot $slot, ActivitySlotAssignment $assignment, ?int $confirmerId): void
    {
        $activity = $slot->activity;
        $record = CharacterRunVerification::firstWhere([
            'activity_id' => $activity->id, 'character_id' => $assignment->character_id,
        ]);
        // Only runs completed through this workflow have prospective participants to correct.
        if ($activity->isArchived() && (! $record?->completed_at || $activity->status !== Activity::STATUS_COMPLETE)) {
            return;
        }
        $character = $assignment->character;
        if (! $character || (! $record && $character->isClaimed())) {
            return;
        }
        $record ??= $this->newRecord($activity, $character, $assignment);
        if ($confirmerId !== null && ($record->user_id !== $character->user_id || (int) $record->generation !== (int) $character->verification_generation)) {
            return;
        }
        if ($record->completed_at && $record->user_id) {
            User::whereKey($record->user_id)->lockForUpdate()->firstOrFail();
        }
        if ($confirmerId !== null && $record->user_id !== null) {
            // A repeated or plugin check-in must not move an already credited attendance or erase independent proof.
            if (! $record->attended_at) {
                $trusted = User::whereKey($confirmerId)->where('created_at', '<=', now()->subDays(30))
                    ->whereHas('characters', fn ($query) => $query->whereNotNull('claimed_at'))->exists();
                $roles = $record->evidence ?? $this->runRoles($activity, $record->user_id);
                $eligible = $trusted && ! $roles['is_host'] && ! $this->slots->isBench($slot)
                    && ! in_array($record->user_id, [$roles['group_owner_id'], $roles['organizer_id'], $confirmerId], true);
                $record->evidence = [
                    ...$roles, 'assignment_id' => $assignment->id,
                    'confirmed_by' => $confirmerId, 'trusted_confirmer' => $trusted,
                ];
                $record->attended_at = $eligible ? $assignment->checked_in_at : null;
            }
        } else {
            $record->attended_at = null;
        }
        $record->save();
        if ($record->completed_at && $record->user_id) {
            $this->recalculate($record->user_id);
        }
    }

    /** Called once within run completion. Existing completed runs are never scanned or backfilled. */
    public function complete(Activity $activity): void
    {
        $latest = $activity->slotAssignments()->with('application:id,user_id')->latest('id')->get()->unique('character_id')->keyBy('character_id');
        $ids = $activity->slots()->whereNotNull('assigned_character_id')->pluck('assigned_character_id')
            ->merge($latest->keys())->unique();
        $characters = Character::whereKey($ids)->whereNull('claimed_at')->get();
        $records = CharacterRunVerification::where('activity_id', $activity->id)->get()->keyBy('character_id');
        $hostIds = $activity->slots()->where('is_host', true)->with('assignedCharacter:id,user_id')->get()
            ->pluck('assignedCharacter.user_id')->filter()->all();
        foreach ($characters as $character) {
            $record = $records->get($character->id) ?? $this->newRecord($activity, $character, $latest->get($character->id));
            if (! $record->evidence) {
                $record->evidence = $this->runRoles($activity, $record->user_id, $hostIds);
                $record->save();
                $records->put($character->id, $record);
            }
        }
        CharacterRunVerification::where('activity_id', $activity->id)->whereNull('completed_at')
            ->update(['completed_at' => $activity->completed_at]);
        foreach ($records->whereNotNull('attended_at')->pluck('user_id')->filter()->unique()->sort() as $userId) {
            $this->recalculate($userId);
        }
    }

    private function runRoles(Activity $activity, ?int $userId, ?array $hostIds = null): array
    {
        $isHost = $hostIds !== null ? in_array($userId, $hostIds, true)
            : $activity->slots()->where('is_host', true)
                ->whereHas('assignedCharacter', fn ($query) => $query->where('user_id', $userId))->exists();

        return ['group_owner_id' => $activity->group->owner_id, 'organizer_id' => $activity->organized_by_user_id, 'is_host' => $isHost];
    }

    private function newRecord(Activity $activity, Character $character, ?ActivitySlotAssignment $assignment): CharacterRunVerification
    {
        $ownerId = $character->user_id;
        if ($assignment?->application_id && $assignment->application?->user_id !== $ownerId) {
            $ownerId = null;
        }

        return new CharacterRunVerification([
            'activity_id' => $activity->id, 'character_id' => $character->id,
            'user_id' => $ownerId, 'generation' => (int) $character->verification_generation,
        ]);
    }

    public function finalizeDue(): void
    {
        CharacterRunVerification::where('pending_until', '<=', now())->select('user_id')->distinct()
            ->chunkById(100, function (Collection $rows) {
                foreach ($rows as $row) {
                    $this->recalculate($row->user_id);
                }
            }, 'user_id');
    }

    /** Replay by server attendance time so a correction can also make a later, previously unused run count. */
    private function recalculate(int $userId): void
    {
        DB::transaction(function () use ($userId) {
            if (! User::whereKey($userId)->lockForUpdate()->first(['id'])) {
                return;
            }
            $records = CharacterRunVerification::where('user_id', $userId)->whereNotNull('completed_at')
                ->where(fn ($query) => $query->whereNotNull('attended_at')->orWhere('status', '!=', CharacterRunVerification::INVALID))
                ->orderBy('attended_at')->orderBy('id')->get();
            $characters = Character::where('user_id', $userId)->whereNull('claimed_at')->orderBy('id')->lockForUpdate()->get();
            $chosen = [];
            $usedRuns = [];
            $verified = [];
            foreach ($records as $record) {
                $key = $record->character_id.'.'.$record->generation;
                $previous = $chosen[$key] ?? [];
                $status = CharacterRunVerification::INVALID;
                $until = null;
                if (! isset($usedRuns[$record->activity_id]) && $this->fitsWindow($record, $previous)) {
                    $usedRuns[$record->activity_id] = true;
                    $chosen[$key][] = $record;
                    $status = CharacterRunVerification::VALID;
                    if (count($chosen[$key]) === 3) {
                        $ready = collect($chosen[$key])->map(fn ($run) => $run->completed_at->max($run->attended_at))->max()->addHours(24);
                        if ($ready->isFuture()) {
                            $status = CharacterRunVerification::PENDING;
                            $until = $ready;
                        } else {
                            $verified[$key] = $ready;
                        }
                    }
                }
                $record->fill(['status' => $status, 'pending_until' => $until]);
                if ($record->isDirty()) {
                    $record->save();
                }
            }
            foreach ($characters as $character) {
                $key = $character->id.'.'.$character->verification_generation;
                $count = count($chosen[$key] ?? []);
                if (isset($verified[$key])) {
                    $character->verified_at ??= $verified[$key];
                } elseif ($character->qualifying_run_count === 3) {
                    $character->verified_at = null;
                }
                $character->qualifying_run_count = $count;
                if ($character->isDirty()) {
                    $character->save();
                }
            }
        }, 3);
    }

    private function fitsWindow(CharacterRunVerification $run, array $previous): bool
    {
        $count = count($previous);
        if (! $run->attended_at || $count >= 3) {
            return false;
        }

        return ($count === 0 || $run->attended_at >= $previous[$count - 1]->attended_at->addHours(24))
            && ($count !== 2 || $run->attended_at >= $previous[0]->attended_at->addDays(7));
    }

    /** @return Collection<int, string> Viewer-specific status keyed by run, including manual and fill-in placements. */
    public function badges(int $userId, Collection $runIds): Collection
    {
        return CharacterRunVerification::where('user_id', $userId)->whereIn('activity_id', $runIds)
            ->whereNotNull('completed_at')->get(['activity_id', 'status'])->groupBy('activity_id')
            ->map(fn ($rows) => $rows->firstWhere('status', CharacterRunVerification::VALID)?->status
                ?? $rows->firstWhere('status', CharacterRunVerification::PENDING)?->status ?? CharacterRunVerification::INVALID);
    }
}
