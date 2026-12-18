<?php

namespace App\Services\GroupApi;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\Character;
use App\Models\DiscordUserIntegration;
use App\Models\GroupIntegration;
use App\Models\GroupMembership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class GroupApiLiveData implements GroupApiDataset
{
    public function group(GroupIntegration $integration): array
    {
        return $integration->group->only(['id', 'name', 'slug', 'description', 'datacenter', 'join_mode']);
    }

    private function visibleRuns(GroupIntegration $integration): Builder
    {
        return Activity::query()->where('group_id', $integration->group_id)->where('status', '!=', Activity::STATUS_DRAFT);
    }

    public function runs(GroupIntegration $integration, array $filters, ?int $id, int $page, int $size): LengthAwarePaginator
    {
        $group = $integration->group;

        return $this->visibleRuns($integration)->with('activityType:id,slug')
            ->when($id !== null, fn ($query) => $query->whereKey($id))
            ->when(isset($filters['from']), fn ($query) => $query->where('starts_at', '>=', $filters['from']))
            ->when(isset($filters['until']), fn ($query) => $query->where('starts_at', '<=', $filters['until']))
            ->orderByRaw('CASE WHEN starts_at IS NULL THEN 1 ELSE 0 END')->orderBy('starts_at')->orderBy('id')
            ->paginate($size, ['*'], 'page', $page)->through(fn (Activity $run): array => [
                'id' => $run->id,
                'title' => $run->title,
                'activity_type' => $run->activityType->slug,
                'status' => $run->status,
                'starts_at' => $run->starts_at?->toIso8601String(),
                'duration_hours' => $run->duration_hours,
                'datacenter' => $run->datacenter,
                'is_public' => $run->is_public,
                'join_method' => $run->external_signup_url !== null ? 'external' : ($run->needs_application ? 'application' : 'self_assign'),
                'external_signup_url' => $run->external_signup_url,
                'is_recurring' => $run->activity_series_id !== null,
                'overview_url' => rtrim(config('app.url'), '/').route('groups.activities.overview', ['locale' => 'en', 'group' => $group, 'activity' => $run], false),
            ]);
    }

    public function members(GroupIntegration $integration, ?int $id, int $page, int $size): LengthAwarePaginator
    {
        $withDiscord = $integration->mode === 'production' && $integration->permits('members:read') && $integration->permits('discord:read');
        $members = GroupMembership::query()->where('group_id', $integration->group_id)
            ->when($id !== null, fn ($query) => $query->whereKey($id))
            ->with('user:id,name')->orderBy('id')->paginate($size, ['*'], 'page', $page);
        $userIds = $members->getCollection()->pluck('user_id');
        // User::characters() intentionally includes verified characters only on other surfaces.
        $characters = Character::query()->whereIn('user_id', $userIds)->orderByDesc('is_primary')->orderBy('id')
            ->get(['user_id', 'name', 'world', 'lodestone_id', 'is_primary', 'verified_at'])->groupBy('user_id');
        $discord = collect();
        if ($withDiscord) {
            $consented = $integration->consents()->where('granted', true)->whereIn('user_id', $userIds)->select('user_id');
            $discord = DiscordUserIntegration::query()->whereNull('revoked_at')->whereIn('user_id', $consented)
                ->get(['user_id', 'discord_user_id', 'username', 'global_name'])->keyBy('user_id');
        }

        return $members->through(function (GroupMembership $membership) use ($characters, $discord) {
            $link = $discord->get($membership->user_id);

            return [
                'id' => $membership->id,
                'display_name' => $membership->user->name,
                'role' => $membership->role,
                'joined_at' => $membership->joined_at?->toIso8601String(),
                'characters' => $characters->get($membership->user_id, collect())->map(fn (Character $character): array => [
                    'name' => $character->name,
                    'world' => $character->world,
                    'lodestone_id' => $character->lodestone_id === null ? null : (string) $character->lodestone_id,
                    'is_primary' => (bool) $character->is_primary,
                    'verified' => $character->isVerified(),
                ])->values()->all(),
                'discord' => $link ? ['id' => (string) $link->discord_user_id, 'username' => $link->username, 'display_name' => $link->global_name] : null,
            ];
        });
    }

    public function applications(GroupIntegration $integration, int $runId, ?int $id, int $page, int $size): LengthAwarePaginator
    {
        $run = $this->visibleRuns($integration)->findOrFail($runId);

        return $run->applications()->when($id !== null, fn ($query) => $query->whereKey($id))
            ->with(['selectedCharacter:id,name,world,lodestone_id', 'answers', 'latestPlacement.slot.fieldValues'])
            ->orderBy('id')->paginate($size, ['*'], 'page', $page)->through($this->application(...));
    }

    private function application(ActivityApplication $application): array
    {
        $character = $application->selectedCharacter;
        $lodestoneId = $application->applicant_lodestone_id ?? $character?->lodestone_id;
        $assignment = $application->latestPlacement;
        $slot = $assignment?->slot;
        $current = $slot && $assignment->ended_at === null && $slot->activity_id === $application->activity_id
            && $slot->assigned_character_id !== null && $slot->assigned_character_id === $assignment->character_id;

        return [
            'id' => $application->id,
            'run_id' => $application->activity_id,
            'character' => [
                'name' => $application->applicant_character_name ?? $character?->name,
                'world' => $application->applicant_world ?? $character?->world,
                'lodestone_id' => $lodestoneId === null ? null : (string) $lodestoneId,
            ],
            'submitted_at' => $application->submitted_at?->toIso8601String(),
            'edited_at' => $application->edited_at?->toIso8601String(),
            'status' => $application->status,
            'placement' => $current ? [
                'slot_id' => $slot->id,
                'kind' => $slot->slot_kind,
                'party' => $slot->filled_group_key ?? $slot->group_key,
                'position' => $slot->position_in_group,
                'fields' => $slot->fieldValues->map(fn ($field): array => [
                    'key' => $field->field_key, 'type' => $field->field_type, 'source' => $field->source, 'value' => $field->value,
                ])->all(),
            ] : null,
            'answers' => $application->answers->map(fn ($answer): array => [
                'key' => $answer->question_key, 'label' => (object) $answer->question_label,
                'type' => $answer->question_type, 'source' => $answer->source, 'value' => $answer->value,
            ])->all(),
        ];
    }
}
