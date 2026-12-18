<?php

namespace App\Services\Groups;

use App\DTOs\QuotaCheck;
use App\Models\Activity;
use App\Models\Group;
use App\Models\User;
use App\Services\Integrations\DiscordGuildRunsChangedService;
use App\Services\Quotas\QuotaService;
use App\Services\Runs\RunAccessService;
use App\Support\Quotas\QuotaKey;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateActivityDetails
{
    public function __construct(
        private readonly RunAccessService $access,
        private readonly QuotaService $quotas,
        private readonly GroupActivityAuditService $audit,
        private readonly DiscordGuildRunsChangedService $discord,
    ) {}

    public function update(Group $group, Activity $activity, User $actor, array $validated): void
    {
        DB::transaction(function () use ($group, $activity, $actor, $validated) {
            // A moderator or the recurring scheduler may schedule the draft while its editor is open.
            $run = $group->activities()->lockForUpdate()->findOrFail($activity->id);
            abort_if($run->isArchived(), 403);

            if (array_key_exists('external_signup_url', $validated) && ! $run->isExternal()) {
                throw ValidationException::withMessages(['external_signup_url' => __('external_runs.method_locked')]);
            }

            $fields = [
                ...Arr::only($validated, ['organized_by_user_id', 'organized_by_character_id', 'title', 'description', 'notes', 'min_item_level', 'target_prog_point_key', 'joining_instructions', 'external_signup_url']),
                ...Arr::whereNotNull(Arr::only($validated, ['starts_at', 'duration_hours', 'datacenter', 'intensity', 'beginner_friendly', 'run_style'])),
                ...$this->access->accessUpdates($run, $validated),
            ];
            $before = $run->only(array_keys($fields));
            $run->fill($fields);
            $run->secret_key = null;
            if (isset($fields['starts_at']) && $this->quotas->runDay($group, $before['starts_at']) !== $this->quotas->runDay($group, $run->starts_at)) {
                $this->quotas->run([new QuotaCheck(QuotaKey::RUNS_PER_DAY, $group, [
                    'starts_at' => $run->starts_at,
                    'exclude_activity_id' => $run->id,
                ])], fn () => $run->save());
            } else {
                $run->save();
            }

            $changes = [];
            foreach ($before as $field => $old) {
                $new = $run->{$field};
                if ($field === 'starts_at') {
                    $old = $old?->toIso8601String();
                    $new = $new?->toIso8601String();
                }
                if ($old !== $new) {
                    $changes[$field] = $field === 'joining_instructions'
                        ? [
                            'old' => $old === null ? null : RunJoiningInstructions::forOverview($old, false),
                            'new' => $new === null ? null : RunJoiningInstructions::forOverview($new, false),
                        ]
                        : ['old' => $old, 'new' => $new];
                }
            }
            if ($changes !== []) {
                $this->audit->logActivityUpdated($run, $actor, $changes);
                $this->discord->notifyChanged($run);
            }
        }, attempts: 3);
    }
}
