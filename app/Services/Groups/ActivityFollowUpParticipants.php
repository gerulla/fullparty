<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivityGroupFollowUp;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Support\Collection;

final class ActivityFollowUpParticipants
{
    public function __construct(private readonly PostRunAttendeeDetails $details) {}

    /**
     * Capture the participating account at completion. Later character transfers
     * must not redirect this prompt or invitation to the character's new owner.
     */
    public function snapshot(Activity $activity, Group $group): array
    {
        $assignments = $this->assignments($activity)->filter(fn (ActivitySlotAssignment $assignment) => $this->attended($assignment));
        $nonMembers = $assignments->map(function (ActivitySlotAssignment $assignment) use ($group) {
            $userId = $assignment->application_id !== null ? $assignment->application?->user_id : $assignment->character?->user_id;
            if ($userId !== null) {
                return $group->hasMember($userId) ? null : 'user:'.$userId;
            }

            return $assignment->application?->guest_account_id
                ? 'guest:'.$assignment->application->guest_account_id
                : 'character:'.$assignment->character_id;
        })->filter()->unique()->count();

        $attendees = $assignments
            ->map(function (ActivitySlotAssignment $assignment): ?array {
                $user = $assignment->application_id !== null
                    ? $assignment->application?->user
                    : $assignment->character?->user;
                if (! $user || $user->banned_at !== null) {
                    return null;
                }

                return ['user' => $user, 'assignment' => $assignment];
            })
            ->filter()
            ->groupBy(fn (array $entry) => $entry['user']->id)
            ->map(fn (Collection $entries) => [
                'user' => $entries->first()['user'],
                'assignment_ids' => $entries->pluck('assignment.id')->all(),
                'characters' => $entries->map(fn (array $entry) => [
                    'id' => $entry['assignment']->character_id,
                    'name' => $entry['assignment']->character?->name,
                    'world' => $entry['assignment']->character?->world,
                    'avatar_url' => $entry['assignment']->character?->avatar_url,
                ])->unique('id')->values()->all(),
            ]);

        return ['non_member_count' => $nonMembers, 'attendees' => $attendees];
    }

    public function eligible(Activity $activity, string $kind, ?int $userId = null): Collection
    {
        return $this->eligibleAttendance($activity, $kind, $userId)[0];
    }

    public function inviteCandidates(Activity $activity): Collection
    {
        [$entries, $attended] = $this->eligibleAttendance($activity, ActivityGroupFollowUp::INVITE_CANDIDATE);
        $details = $this->details->byAssignment($activity, $attended->only($entries->pluck('assignment_ids')->flatten()->all()));

        return $entries->map(function (ActivityGroupFollowUp $entry) use ($attended, $details) {
            $characters = collect($entry->characters)->keyBy('id');
            $rows = $attended->only($entry->assignment_ids)->map(function ($assignment) use ($entry, $characters, $details) {
                $character = $characters->get($assignment->character_id, ['id' => $assignment->character_id, 'name' => $assignment->character?->name]);

                return [
                    ...$details->get($assignment->id),
                    ...$character,
                    'avatar_url' => $entry->user->avatar_url ?: ($character['avatar_url'] ?? $assignment->character?->avatar_url),
                ];
            })->values();

            return ['user_id' => $entry->user_id, 'characters' => $rows->all()];
        });
    }

    /** @return array{Collection, ModelCollection} Eligible accounts and their latest attended placements keyed by ID. */
    private function eligibleAttendance(Activity $activity, string $kind, ?int $userId = null): array
    {
        if ($activity->status !== Activity::STATUS_COMPLETE) {
            return [collect(), new ModelCollection];
        }

        $entries = ActivityGroupFollowUp::query()
            ->with('user')
            ->where('activity_id', $activity->id)->where('kind', $kind)
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))->get();
        if ($entries->isEmpty()) {
            return [$entries, new ModelCollection];
        }
        $group = $activity->group()->with(['memberships', 'bans'])->firstOrFail();
        $characterIds = $entries->flatMap(fn ($entry) => collect($entry->characters)->pluck('id'))->unique()->all();
        $attended = $this->assignments($activity, $characterIds)->filter(fn ($assignment) => $this->attended($assignment))->keyBy('id');

        $eligible = $entries
            ->filter(fn (ActivityGroupFollowUp $entry) => $entry->user
                && $this->canJoin($group, $entry->user)
                && $attended->only($entry->assignment_ids ?? [])->isNotEmpty())
            ->keyBy('user_id');

        return [$eligible, $attended];
    }

    public function canJoin(Group $group, User $user): bool
    {
        return $user->banned_at === null && ! $group->isBanned($user->id) && ! $group->hasMember($user->id);
    }

    private function assignments(Activity $activity, ?array $characterIds = null): Collection
    {
        return $activity->slotAssignments()->with(['slot', 'application.user', 'character.user'])
            ->when($characterIds !== null, fn ($query) => $query->whereIn('character_id', $characterIds))
            ->orderByDesc('assigned_at')->orderByDesc('id')->get()->unique('character_id');
    }

    private function attended(ActivitySlotAssignment $assignment): bool
    {
        return in_array($assignment->attendance_status, [ActivitySlotAssignment::STATUS_CHECKED_IN, ActivitySlotAssignment::STATUS_LATE], true)
            && $assignment->slot !== null && $assignment->slot->slot_kind !== ActivitySlot::SLOT_KIND_BENCH
            && ($assignment->application_id === null || ($assignment->application !== null
                && ! in_array($assignment->application->status, [ActivityApplication::STATUS_WITHDRAWN, ActivityApplication::STATUS_DECLINED, ActivityApplication::STATUS_CANCELLED], true)));
    }
}
