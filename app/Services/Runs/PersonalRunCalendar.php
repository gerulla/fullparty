<?php

namespace App\Services\Runs;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\Character;
use App\Models\CharacterRunVerification;
use App\Models\User;
use App\Services\Characters\ParticipationVerification;
use App\Services\Groups\ActivityIndexItemSerializer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class PersonalRunCalendar
{
    public function __construct(
        private readonly RunAccessService $access,
        private readonly RunParticipationService $participation,
        private readonly ActivityIndexItemSerializer $serializer,
        private readonly ParticipationVerification $verification,
    ) {}

    public function forFourWeeks(User $user, CarbonImmutable $firstDay): array
    {
        $applicationStatuses = [...ActivityApplication::ACTIVE_STATUSES, ActivityApplication::STATUS_CANCELLED];
        $characterIds = Character::where('user_id', $user->id)->pluck('id');
        $runs = $this->access->scopeVisibleTo(Activity::query(), $user->id)
            // Include both UTC edge days so switching LT/ST can regroup the loaded runs.
            ->where('starts_at', '>=', $firstDay->subDay())
            ->where('starts_at', '<', $firstDay->addWeeks(4)->addDay())
            ->where(fn (Builder $runs) => $runs->where('organized_by_user_id', $user->id)
                ->orWhereHas('applications', fn (Builder $applications) => $applications
                    ->where('user_id', $user->id)
                    ->whereIn('status', $applicationStatuses))
                ->orWhereHas('slots', fn (Builder $slots) => $slots->whereIn('assigned_character_id', $characterIds))
                ->orWhereIn('activities.id', CharacterRunVerification::select('activity_id')->where('user_id', $user->id)->whereNotNull('completed_at'))
                ->orWhereHas('followers', fn (Builder $users) => $users->whereKey($user->id))
                ->orWhereHas('savedByUsers', fn (Builder $users) => $users->whereKey($user->id)))
            ->withExists(['followers as is_following' => fn (Builder $users) => $users->whereKey($user->id)])
            ->withExists(RunBookmarkState::existsRelations($user->id))
            ->with([
                'group.memberships' => fn ($query) => $query->where('user_id', $user->id),
                'group.bans' => fn ($query) => $query->where('user_id', $user->id),
                'organizer', 'organizerCharacter', 'activityType', 'activityTypeVersion',
                'slots:id,activity_id,assigned_character_id,slot_kind,group_key',
                'applications:id,activity_id,user_id,status', 'progressMilestones:id,activity_id',
            ])
            ->orderBy('starts_at')->orderBy('id')->get();

        $statuses = $this->participation->statusesFor($runs, $user->id);
        $verification = $this->verification->badges($user->id, $runs->pluck('id'));

        return $runs->map(fn (Activity $run): array => [
            ...$this->serializer->serialize($run, $user->id, $run->group->hasModeratorAccess($user->id)),
            'participation_status' => $statuses[$run->id] ?? null,
            'verification_status' => $verification->get($run->id),
            'is_following' => (bool) $run->is_following,
            'is_bookmark_only' => $run->is_saved && ! $run->is_following && (int) $run->organized_by_user_id !== $user->id
                && ! $verification->has($run->id)
                && ! $run->applications->contains(fn ($application) => (int) $application->user_id === $user->id
                    && in_array($application->status, $applicationStatuses, true))
                && $run->slots->whereIn('assigned_character_id', $characterIds)->isEmpty(),
        ])->all();
    }
}
