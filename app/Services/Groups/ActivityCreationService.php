<?php

namespace App\Services\Groups;

use App\DTOs\QuotaCheck;
use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotCompositionHint;
use App\Models\ActivityTypeVersion;
use App\Models\CharacterClass;
use App\Models\Group;
use App\Models\User;
use App\Services\Integrations\DiscordGuildRunsChangedService;
use App\Services\Notifications\GroupUpdateNotificationService;
use App\Services\Quotas\QuotaService;
use App\Support\ActivityCompositionPresets;
use App\Support\Quotas\QuotaKey;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ActivityCreationService
{
    public function __construct(
        private readonly QuotaService $quotas,
        private readonly GroupActivityAuditService $audit,
        private readonly GroupUpdateNotificationService $notifications,
        private readonly DiscordGuildRunsChangedService $discord,
    ) {}

    public function create(Group $group, ActivityTypeVersion $version, array $attributes, ?User $actor): Activity
    {
        return $this->quotas->run([
            new QuotaCheck(QuotaKey::FUTURE_RUNS, $group),
            new QuotaCheck(QuotaKey::RUNS_PER_DAY, $group, ['starts_at' => $attributes['starts_at']]),
        ], function () use ($group, $version, $attributes, $actor) {
            $activity = $group->activities()->create([
                ...$attributes,
                'activity_type_id' => $version->activity_type_id,
                'activity_type_version_id' => $version->id,
            ]);
            $activity->setRelation('group', $group);
            if (! $activity->isExternal()) {
                $this->materializeSlots($activity, $version);
            }
            $this->materializeProgressMilestones($activity, $version);
            $this->audit->logActivityCreated($activity, $actor);
            DB::afterCommit(function () use ($activity, $actor) {
                $this->discord->notifyChanged($activity);
                $this->notifications->notifyRunCreated($activity, $actor);
            });

            return $activity;
        });
    }

    private function materializeSlots(Activity $activity, ActivityTypeVersion $activityTypeVersion): void
    {
        $slotDefinitions = $activityTypeVersion->slot_schema ?? [];
        $groups = $activityTypeVersion->layout_schema['groups'] ?? [];
        $benchSize = max(0, (int) ($activityTypeVersion->bench_size ?? 0));
        $sortOrder = 1;

        foreach ($groups as $groupDefinition) {
            $groupKey = (string) ($groupDefinition['key'] ?? 'group');
            $groupLabel = is_array($groupDefinition['label'] ?? null) ? $groupDefinition['label'] : ['en' => $groupKey];
            $size = max(1, (int) ($groupDefinition['size'] ?? 1));
            $compositionHints = $this->compositionHintsByPosition($groupDefinition);

            for ($position = 1; $position <= $size; $position++) {
                $slot = $activity->slots()->create([
                    'slot_kind' => ActivitySlot::SLOT_KIND_ROSTER,
                    'group_key' => $groupKey,
                    'group_label' => $groupLabel,
                    'slot_key' => sprintf('%s-slot-%d', $groupKey, $position),
                    'slot_label' => ['en' => sprintf('%s %d', $groupLabel['en'] ?? $groupKey, $position)],
                    'position_in_group' => $position,
                    'sort_order' => $sortOrder,
                ]);

                foreach ($slotDefinitions as $fieldDefinition) {
                    $slot->fieldValues()->create([
                        'field_key' => (string) ($fieldDefinition['key'] ?? ''),
                        'field_label' => is_array($fieldDefinition['label'] ?? null) ? $fieldDefinition['label'] : ['en' => (string) ($fieldDefinition['key'] ?? '')],
                        'field_type' => (string) ($fieldDefinition['type'] ?? 'text'),
                        'source' => $fieldDefinition['source'] ?? null,
                        'value' => null,
                    ]);
                }

                $this->materializeCompositionHints($slot, $compositionHints->get($position, []));

                $sortOrder++;
            }
        }

        for ($position = 1; $position <= $benchSize; $position++) {
            $activity->slots()->create([
                'slot_kind' => ActivitySlot::SLOT_KIND_BENCH,
                'group_key' => ActivitySlotBench::GROUP_KEY,
                'group_label' => ['en' => 'Bench'],
                'slot_key' => sprintf('%s-slot-%d', ActivitySlotBench::GROUP_KEY, $position),
                'slot_label' => ['en' => sprintf('Bench %d', $position)],
                'position_in_group' => $position,
                'sort_order' => $sortOrder,
            ]);

            $sortOrder++;
        }
    }

    /**
     * @param  array<string, mixed>  $groupDefinition
     * @return Collection<int, array<int, array<string, mixed>>>
     */
    private function compositionHintsByPosition(array $groupDefinition): Collection
    {
        return collect($groupDefinition['composition_hints'] ?? [])
            ->filter(fn ($hint): bool => is_array($hint))
            ->mapWithKeys(function (array $hint): array {
                $position = (int) ($hint['position'] ?? 0);

                if ($position < 1) {
                    return [];
                }

                return [$position => is_array($hint['accepts'] ?? null) ? $hint['accepts'] : []];
            });
    }

    /**
     * @param  array<int, array<string, mixed>>  $accepts
     */
    private function materializeCompositionHints(ActivitySlot $slot, array $accepts): void
    {
        foreach (array_values($accepts) as $index => $accept) {
            if (! is_array($accept)) {
                continue;
            }

            $type = (string) ($accept['type'] ?? '');
            $key = (string) ($accept['key'] ?? '');

            if ($key === '' || ! in_array($type, [ActivitySlotCompositionHint::TYPE_ROLE, ActivitySlotCompositionHint::TYPE_CLASS], true)) {
                continue;
            }

            $characterClass = $type === ActivitySlotCompositionHint::TYPE_CLASS
                ? $this->resolveCharacterClassHint($key)
                : null;

            $slot->compositionHints()->create([
                'hint_type' => $type,
                'hint_key' => $key,
                'role_key' => $type === ActivitySlotCompositionHint::TYPE_ROLE
                    ? $key
                    : $this->roleKeyForCharacterClassHint($characterClass),
                'character_class_id' => $characterClass?->id,
                'sort_order' => $index + 1,
            ]);
        }
    }

    private function resolveCharacterClassHint(string $key): ?CharacterClass
    {
        static $classesByShorthand = null;

        $classesByShorthand ??= CharacterClass::query()
            ->get(['id', 'name', 'shorthand', 'role'])
            ->keyBy(fn (CharacterClass $characterClass): string => strtolower($characterClass->shorthand));

        return $classesByShorthand->get(strtolower($key));
    }

    private function roleKeyForCharacterClassHint(?CharacterClass $characterClass): ?string
    {
        if (! $characterClass) {
            return null;
        }

        $role = strtolower($characterClass->role);

        if ($role === ActivityCompositionPresets::ROLE_TANK) {
            return ActivityCompositionPresets::ROLE_TANK;
        }

        if ($role === ActivityCompositionPresets::ROLE_HEALER) {
            return ActivityCompositionPresets::ROLE_HEALER;
        }

        return ActivityCompositionPresets::ROLE_DPS;
    }

    private function materializeProgressMilestones(Activity $activity, ActivityTypeVersion $activityTypeVersion): void
    {
        $milestones = $activityTypeVersion->progress_schema['milestones'] ?? [];

        foreach ($milestones as $index => $milestoneDefinition) {
            $activity->progressMilestones()->create([
                'milestone_key' => (string) ($milestoneDefinition['key'] ?? ('milestone-'.($index + 1))),
                'milestone_label' => is_array($milestoneDefinition['label'] ?? null) ? $milestoneDefinition['label'] : ['en' => (string) ($milestoneDefinition['key'] ?? 'Milestone')],
                'sort_order' => (int) ($milestoneDefinition['order'] ?? $index + 1),
                'kills' => 0,
                'best_progress_percent' => null,
                'source' => null,
                'notes' => null,
            ]);
        }
    }
}
