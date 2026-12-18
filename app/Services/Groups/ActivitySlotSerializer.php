<?php

namespace App\Services\Groups;

use App\Http\Controllers\Concerns\InteractsWithActivitySlotFieldDisplay;
use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\ActivitySlotFieldValue;
use App\Models\ActivityTypeVersion;
use App\Services\Groups\ApplicantQueue\ApplicationAnswerPresenter;
use Illuminate\Support\Collection;

class ActivitySlotSerializer
{
    use InteractsWithActivitySlotFieldDisplay;

    /**
     * @var array<int, array<int, array<string, mixed>>>
     */
    private array $slotSchemaByActivityId = [];

    /** @var array<int, list<string>> */
    private array $designationsByActivityId = [];

    public function __construct(
        private readonly ActivitySlotBench $slotBench,
        private readonly ActivitySlotKind $slotKind,
        private readonly ActivitySlotRaidPositions $raidPositions,
        private readonly ActivitySlotStateTokenService $slotStateTokenService,
        private readonly ApplicationAnswerPresenter $applicationAnswerPresenter,
        private readonly ActivitySlotApplicationMatchService $applicationMatchService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function serialize(ActivitySlot $slot, bool $forEditor = false): array
    {
        $attendanceAssignment = $this->slotStateTokenService->resolveActiveAssignment($slot);
        $positions = $this->raidPositions->choices($slot, $this->slotSchemaForSlot($slot));
        $typeDesignations = $this->designationsByActivityId[$slot->activity_id]
            ??= ActivitySlot::availableDesignationsForActivityType($slot->activity?->activityType?->slug);

        return [
            'id' => $slot->id,
            'slot_kind' => $this->serializedSlotKind($slot),
            'group_key' => $slot->group_key,
            'group_label' => $slot->group_label,
            'filled_group_key' => $slot->filled_group_key,
            'filled_group_label' => $slot->filled_group_label,
            'slot_key' => $slot->slot_key,
            'slot_label' => $this->serializedSlotLabel($slot),
            'position_in_group' => $slot->position_in_group,
            'sort_order' => $slot->sort_order,
            'is_bench' => $this->slotBench->isBench($slot),
            'is_fill_in' => $this->slotKind->isFillIn($slot),
            ...$slot->designationState(),
            'available_designations' => array_values(array_intersect($typeDesignations, array_keys($this->slotKind->designationColumns($slot)))),
            'assigned_character_id' => $slot->assigned_character_id,
            'application_review_required' => $slot->application_review_required_at !== null,
            'application_review_required_at' => $slot->application_review_required_at?->toIso8601String(),
            'application_review_required_application_id' => $slot->application_review_required_application_id,
            'assignment_source' => $attendanceAssignment?->assignment_source,
            'assignment_application_id' => $attendanceAssignment?->application_id,
            'can_return_to_queue' => $attendanceAssignment?->application_id !== null,
            'attendance_status' => $attendanceAssignment?->attendance_status ?? ($slot->assigned_character_id ? 'assigned' : null),
            'checked_in_at' => $attendanceAssignment?->checked_in_at?->toIso8601String(),
            'state_token' => $this->slotStateTokenService->generate($slot),
            'shift_drop_positions' => $positions ? [
                'field' => $positions['field'],
                'keys' => array_column($positions['options'], 'key'),
            ] : null,
            'shift_drop_class_roles' => $this->raidPositions->classRoles($slot, $positions),
            'composition_hints' => $slot->compositionHints->map(fn ($hint) => [
                'id' => $hint->id,
                'type' => $hint->hint_type,
                'key' => $hint->hint_key,
                'role_key' => $hint->role_key,
                'character_class_id' => $hint->character_class_id,
                'sort_order' => $hint->sort_order,
                'character_class' => $hint->characterClass ? [
                    'id' => $hint->characterClass->id,
                    'name' => $hint->characterClass->name,
                    'shorthand' => $hint->characterClass->shorthand,
                    'role' => $hint->characterClass->role,
                    'icon_url' => $hint->characterClass->icon_url,
                    'flaticon_url' => $hint->characterClass->flaticon_url,
                ] : null,
            ])->values(),
            'assigned_character' => $slot->assignedCharacter ? [
                'id' => $slot->assignedCharacter->id,
                'user_id' => $slot->assignedCharacter->user_id,
                'name' => $slot->assignedCharacter->name,
                'avatar_url' => $slot->assignedCharacter->avatar_url,
                'world' => $slot->assignedCharacter->world,
                'datacenter' => $slot->assignedCharacter->datacenter,
            ] : null,
            'application_field_groups' => $this->serializeApplicationFieldGroups($slot, $attendanceAssignment),
            'application_matches' => $this->applicationMatchService->build($slot, $attendanceAssignment, $forEditor),
            'field_values' => $this->orderedFieldValues($slot)->map(fn ($fieldValue) => [
                'id' => $fieldValue->id,
                'field_key' => $fieldValue->field_key,
                'field_label' => $fieldValue->field_label,
                'field_type' => $fieldValue->field_type,
                'source' => $fieldValue->source,
                'value' => $fieldValue->value,
                ...($forEditor && $slot->assigned_character_id && $fieldValue->tentative_phantom_jobs
                    ? ['tentative_phantom_jobs' => $fieldValue->tentative_phantom_jobs] : []),
                'display_value' => $this->resolveSlotFieldDisplayValue($fieldValue),
                'display_meta' => $this->resolveSlotFieldDisplayMeta($fieldValue),
            ])->values(),
        ];
    }

    /**
     * @return Collection<int, ActivitySlotFieldValue>
     */
    private function orderedFieldValues(ActivitySlot $slot): Collection
    {
        $schemaOrder = collect($this->slotSchemaForSlot($slot))
            ->values()
            ->mapWithKeys(fn (array $field, int $index): array => [
                (string) ($field['key'] ?? '') => $index,
            ])
            ->filter(fn (int $index, string $key): bool => $key !== '')
            ->all();

        return $slot->fieldValues
            ->sort(function (ActivitySlotFieldValue $first, ActivitySlotFieldValue $second) use ($schemaOrder): int {
                return [
                    $this->fieldOrder($first, $schemaOrder),
                    (int) $first->id,
                ] <=> [
                    $this->fieldOrder($second, $schemaOrder),
                    (int) $second->id,
                ];
            })
            ->values();
    }

    /**
     * @param  array<string, int>  $schemaOrder
     */
    private function fieldOrder(ActivitySlotFieldValue $fieldValue, array $schemaOrder): int
    {
        return $schemaOrder[$fieldValue->field_key] ?? $this->fallbackFieldOrder($fieldValue);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function slotSchemaForSlot(ActivitySlot $slot): array
    {
        $activityId = (int) $slot->activity_id;

        if (array_key_exists($activityId, $this->slotSchemaByActivityId)) {
            return $this->slotSchemaByActivityId[$activityId];
        }

        $activityTypeVersion = null;

        if ($slot->relationLoaded('activity') && $slot->activity instanceof Activity) {
            $activityTypeVersion = $slot->activity->relationLoaded('activityTypeVersion')
                ? $slot->activity->activityTypeVersion
                : null;

            if (! $activityTypeVersion instanceof ActivityTypeVersion && $slot->activity->activity_type_version_id) {
                $activityTypeVersion = ActivityTypeVersion::query()->find($slot->activity->activity_type_version_id);
            }
        }

        if (! $activityTypeVersion instanceof ActivityTypeVersion) {
            $activityTypeVersionId = Activity::query()
                ->whereKey($activityId)
                ->value('activity_type_version_id');

            $activityTypeVersion = $activityTypeVersionId
                ? ActivityTypeVersion::query()->find($activityTypeVersionId)
                : null;
        }

        return $this->slotSchemaByActivityId[$activityId] = is_array($activityTypeVersion?->slot_schema)
            ? $activityTypeVersion->slot_schema
            : [];
    }

    private function fallbackFieldOrder(ActivitySlotFieldValue $fieldValue): int
    {
        return match ($fieldValue->source) {
            'character_classes' => 10,
            'phantom_jobs' => 20,
            'bozja_holsters' => 30,
            default => 100,
        };
    }

    private function serializedSlotKind(ActivitySlot $slot): string
    {
        if ($this->slotBench->isBench($slot)) {
            return ActivitySlot::SLOT_KIND_BENCH;
        }

        if ($this->slotKind->isFillIn($slot)) {
            return ActivitySlot::SLOT_KIND_FILL_IN;
        }

        return ActivitySlot::SLOT_KIND_ROSTER;
    }

    /**
     * @return array<string, string>
     */
    private function serializedSlotLabel(ActivitySlot $slot): array
    {
        if (! $this->slotKind->isFillIn($slot)) {
            return is_array($slot->slot_label) ? $slot->slot_label : ['en' => (string) $slot->slot_key];
        }

        $baseLabel = $this->fillInBaseLabel($slot);
        $filledGroupLabel = is_array($slot->filled_group_label) ? $slot->filled_group_label : [];

        if ($filledGroupLabel === []) {
            return $baseLabel;
        }

        $locales = array_values(array_unique([
            'en',
            'de',
            'fr',
            'ja',
            ...array_keys($baseLabel),
            ...array_keys($filledGroupLabel),
        ]));

        return collect($locales)
            ->mapWithKeys(function (string $locale) use ($baseLabel, $filledGroupLabel, $slot): array {
                $base = $this->localizedSlotLabel($baseLabel, $locale, (string) $slot->slot_key);
                $party = $this->localizedSlotLabel($filledGroupLabel, $locale, '');

                return [$locale => trim($base.' '.$party)];
            })
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function fillInBaseLabel(ActivitySlot $slot): array
    {
        $position = max(1, (int) $slot->position_in_group);

        return [
            'en' => __('ui.fill_in', ['number' => $position], 'en'),
            'de' => __('ui.fill_in', ['number' => $position], 'de'),
            'fr' => __('ui.fill_in', ['number' => $position], 'fr'),
            'ja' => __('ui.fill_in', ['number' => $position], 'ja'),
        ];
    }

    /**
     * @param  array<string, mixed>  $label
     */
    private function localizedSlotLabel(array $label, string $locale, string $fallback): string
    {
        $value = $label[$locale] ?? $label['en'] ?? reset($label) ?: $fallback;

        return is_scalar($value) ? (string) $value : $fallback;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeApplicationFieldGroups(ActivitySlot $slot, ?ActivitySlotAssignment $attendanceAssignment): array
    {
        if (! $this->slotBench->isBench($slot) || ! $attendanceAssignment?->relationLoaded('application')) {
            return [];
        }

        $application = $attendanceAssignment->application;

        if (! $application || ! $application->relationLoaded('answers')) {
            return [];
        }

        return $application->answers
            ->map(function ($answer) {
                $displayItems = $this->applicationAnswerPresenter->presentDisplayItems($answer->source, $answer->value);

                if ($displayItems === []) {
                    return null;
                }

                return [
                    'question_key' => (string) $answer->question_key,
                    'question_label' => is_array($answer->question_label) ? $answer->question_label : ['en' => (string) $answer->question_key],
                    'source' => $answer->source,
                    'items' => $displayItems,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
