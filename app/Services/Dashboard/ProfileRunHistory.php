<?php

namespace App\Services\Dashboard;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlotAssignment;
use App\Models\User;
use App\Services\Characters\CharacterTransferHistory;
use App\Services\Runs\RunAccessService;
use Illuminate\Database\Eloquent\Builder;

final class ProfileRunHistory
{
    public function __construct(
        private readonly RunAccessService $access,
        private readonly CharacterTransferHistory $transferHistory,
    ) {}

    public function page(User $user, ?User $viewer, array $before = []): array
    {
        $characters = $user->characters()->select('characters.id');
        $runs = $this->access->scopeVisibleTo(Activity::query(), $user->id)
            ->where('starts_at', '<=', now())
            ->where(fn (Builder $runs) => $runs->where('organized_by_user_id', $user->id)
                ->orWhereHas('applications', fn (Builder $applications) => $applications->where('user_id', $user->id)
                    ->whereIn('status', [ActivityApplication::STATUS_ASSIGNED, ActivityApplication::STATUS_ON_BENCH]))
                ->orWhereHas('slots', fn (Builder $slots) => $slots->whereIn('assigned_character_id', $characters)
                    ->tap(fn ($query) => $this->transferHistory->excludeUnaccepted($query, 'activity_slots.assigned_character_id', 'activity_slots.activity_id')))
                ->orWhereHas('slotAssignments', fn (Builder $assignments) => $assignments->whereIn('character_id', $characters)
                    ->where(fn (Builder $attendance) => $attendance->whereIn('attendance_status', [ActivitySlotAssignment::STATUS_CHECKED_IN, ActivitySlotAssignment::STATUS_LATE])
                        ->orWhere(fn (Builder $active) => $active->whereNull('ended_at')->where('attendance_status', ActivitySlotAssignment::STATUS_ASSIGNED)))
                    ->tap(fn ($query) => $this->transferHistory->excludeUnaccepted($query, 'activity_slot_assignments.character_id', 'activity_slot_assignments.activity_id'))))
            ->with(['group:id,name,slug', 'activityTypeVersion:id,name,prog_points,small_image_url,banner_image_url'])
            ->when($before, fn (Builder $runs) => $runs->where(fn (Builder $older) => $older
                ->where('starts_at', '<', $before['before_date'])
                ->orWhere(fn (Builder $sameDate) => $sameDate->where('starts_at', $before['before_date'])->where('id', '<', $before['before_id']))))
            ->orderByDesc('starts_at')->orderByDesc('id')
            ->limit(16)->get(['id', 'starts_at', 'title', 'status', 'group_id', 'activity_type_version_id', 'target_prog_point_key']);
        $page = $runs->take(15);
        $linkable = $viewer?->is($user) ? $page->modelKeys() : $this->access
            ->scopeVisibleTo(Activity::query()->whereKey($page->modelKeys()), $viewer?->id)->pluck('id')->all();

        return [
            'data' => $page->map(fn (Activity $run) => [
                'id' => $run->id,
                'title' => $run->title,
                'activity' => $run->activityTypeVersion?->name,
                'image' => $run->targetProgPointBannerUrl() ?: ($run->activityTypeVersion?->small_image_url ?: $run->bannerImageUrl()),
                'starts_at' => $run->starts_at->toIso8601String(),
                'status' => $run->status,
                'group' => $run->group->name,
                'url' => in_array($run->id, $linkable, true)
                    ? route('groups.activities.overview', ['group' => $run->group, 'activity' => $run], false) : null,
            ])->all(),
            'next_cursor' => $runs->count() > 15 ? [
                'before_date' => $page->last()->starts_at->toDateTimeString(),
                'before_id' => $page->last()->id,
            ] : null,
        ];
    }
}
