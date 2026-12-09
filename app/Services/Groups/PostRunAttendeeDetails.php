<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivitySlotAssignment;
use App\Models\CharacterClass;
use App\Models\PhantomJob;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Support\Collection;

final class PostRunAttendeeDetails
{
    public function __construct(
        private readonly ActivitySlotKind $slotKind,
        private readonly ActivityRosterSummaryPresetBuilder $presets,
    ) {}

    /** Resolve icons once for the list, using the class and job recorded on each attended placement. */
    public function byAssignment(Activity $activity, ModelCollection $assignments): Collection
    {
        if ($assignments->isEmpty()) {
            return collect();
        }

        $multipleParties = ActivitySlotKind::mainRosterQuery($activity->slots()->getQuery())->distinct()->count('group_key') > 1;
        $forkedTower = $this->presets->usesGroupPhantomCompositions($activity);
        $schemaKeys = collect($activity->activityTypeVersion?->slot_schema)->pluck('key', 'source');
        $classes = CharacterClass::all(['id', 'name', 'shorthand', 'icon_url', 'flaticon_url'])->keyBy('id');
        $phantomJobs = $forkedTower ? PhantomJob::all(['id', 'name', 'icon_url', 'transparent_icon_url'])->keyBy('id') : collect();
        $assignments->loadMissing('slot.fieldValues');

        return $assignments->mapWithKeys(function (ActivitySlotAssignment $assignment) use ($multipleParties, $forkedTower, $schemaKeys, $classes, $phantomJobs) {
            $slot = $assignment->slot;
            $fillIn = $this->slotKind->isFillIn($slot);
            $partyKey = $fillIn ? $slot->filled_group_key : $slot->group_key;

            return [$assignment->id => [
                'world' => $assignment->character?->world,
                'party' => $multipleParties && $partyKey ? [
                    'key' => $partyKey,
                    'label' => $fillIn ? $slot->filled_group_label : $slot->group_label,
                ] : null,
                'character_class' => $this->job($assignment, 'character_classes', $schemaKeys->get('character_classes', 'character_class'), $classes),
                'phantom_job' => $forkedTower
                    ? $this->job($assignment, 'phantom_jobs', $schemaKeys->get('phantom_jobs', 'phantom_job'), $phantomJobs)
                    : null,
            ]];
        });
    }

    private function job(ActivitySlotAssignment $assignment, string $source, string $key, Collection $catalog): ?array
    {
        $field = $assignment->slot->fieldValues->firstWhere('source', $source);
        $snapshot = $assignment->field_values_snapshot ?? [];
        $value = $snapshot[$field?->field_key ?? $key] ?? $snapshot[$key] ?? null;
        // Older placements may have only the slot values. Never borrow a replacement player's job.
        if ($value === null && (int) $assignment->slot->assigned_character_id === (int) $assignment->character_id) {
            $value = $field?->value;
        }
        if (is_array($value) && array_is_list($value)) {
            $value = $value[0] ?? null;
        }
        $stored = is_array($value) ? $value : (is_numeric($value) ? ['id' => $value] : ['name' => $value]);
        $job = $catalog->get($stored['id'] ?? null);
        $name = $job?->name ?? $stored['name'] ?? null;
        if (blank($name)) {
            return null;
        }

        return [
            'name' => $name,
            'icon_url' => $job?->transparent_icon_url ?? $job?->icon_url ?? $job?->flaticon_url ?? $stored['icon_url'] ?? null,
        ];
    }
}
