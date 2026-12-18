<?php

namespace App\Services\Groups;

use App\Models\ActivitySlot;
use App\Models\Character;
use App\Models\CharacterClass;
use App\Support\RaidPositionRoles;
use Illuminate\Validation\ValidationException;

class ActivitySlotRaidPositions
{
    private array $optionsByActivityAndField = [];

    public function __construct(
        private readonly ActivitySlotFieldDefinitionBuilder $definitions,
        private readonly ActivitySlotKind $slotKind,
    ) {}

    /** Return the actual field and its eligible stored options, keyed by their schema values. */
    public function choices(ActivitySlot $slot, array $slotSchema, bool $unrestricted = false): ?array
    {
        if ($this->slotKind->isBench($slot)) {
            return null;
        }

        foreach ($slotSchema as $field) {
            $key = $field['key'] ?? '';
            if (! RaidPositionRoles::isPositionField($field) || ! $slot->fieldValues->contains('field_key', $key)) {
                continue;
            }

            $options = $this->optionsByActivityAndField[$slot->activity_id][$key] ??= collect($this->definitions->resolveOptions($field))
                ->reject(fn ($option) => $option['key'] === 'any')
                ->keyBy('key')->all();
            $multiple = ($field['type'] ?? '') === 'multi_select';
            if ($unrestricted) {
                return ['field' => $key, 'options' => $options, 'multiple' => $multiple];
            }
            $allowed = [];
            foreach ($slot->compositionHints as $hint) {
                $role = strtolower($hint->characterClass?->role ?? $hint->role_key ?? $hint->hint_key);
                foreach (RaidPositionRoles::codesForHint($role) as $code) {
                    $allowed[$code] = true;
                }
            }
            $slotCode = RaidPositionRoles::code($slot->slot_label['en'] ?? $slot->slot_key);
            $eligible = [];
            foreach ($options as $option) {
                $code = RaidPositionRoles::code($option['key']);
                $labelCode = RaidPositionRoles::code($option['label']['en'] ?? '');
                if ($allowed && ! isset($allowed[$code]) && ! isset($allowed[$labelCode])) {
                    continue;
                }
                $eligible[$option['key']] = $option;
                if ($slotCode !== '' && in_array($slotCode, [$code, $labelCode], true)) {
                    $eligible = [$option['key'] => $option];
                    break;
                }
            }

            return ['field' => $key, 'options' => $eligible, 'multiple' => $multiple];
        }

        return null;
    }

    /** Null means the slot has no class-role restriction. */
    public function classRoles(ActivitySlot $slot, ?array $positions): ?array
    {
        if ($positions !== null) {
            $roles = collect($positions['options'])->map(fn ($option) => RaidPositionRoles::forOption($option));
            if (! $roles->contains(null)) {
                return $roles->unique()->values()->all();
            }
        }

        $roles = $slot->compositionHints->flatMap(function ($hint) {
            $role = $hint->characterClass?->role ?? $hint->role_key ?? $hint->hint_key;

            return $role === 'dps' ? ['melee dps', 'physical ranged dps', 'magic ranged dps'] : [$role];
        })->filter()->unique()->values();

        return $roles->isEmpty() ? null : $roles->all();
    }

    public function reselectedFields(ActivitySlot $target, Character $character, array $selection): array
    {
        $schema = $target->activity->activityTypeVersion?->slot_schema ?? [];
        $unrestricted = ($selection['reselection'] ?? null) === 'unrestricted';
        $choices = $this->choices($target, $schema, $unrestricted);
        $position = $choices['options'][$selection['raid_position'] ?? ''] ?? null;
        if (! $position && isset($selection['raid_position'])) {
            throw ValidationException::withMessages([
                'raid_position' => __('errors.selected_raid_position_values_must_be_valid_options_for_this_field'),
            ]);
        }
        $values = [];
        if ($position) {
            $value = ['key' => $position['key'], 'label' => $position['label']];
            $values[$choices['field']] = $choices['multiple'] ? [$value] : $value;
        }
        if (! isset($selection['character_class_id'])) {
            return $values;
        }
        $field = collect($schema)->first(fn ($field) => ($field['source'] ?? '') === 'character_classes'
            && $target->fieldValues->contains('field_key', $field['key']));
        $class = CharacterClass::find($selection['character_class_id']);
        $role = $position ? RaidPositionRoles::forOption($position) : null;
        $roles = $unrestricted ? null : ($role ? [$role] : $this->classRoles($target, $choices));
        if (! $field || ! $class || ($roles !== null && ! in_array($class->role, $roles, true))) {
            throw ValidationException::withMessages([
                'character_class_id' => __('errors.selected_slot_values_must_be_valid_options_for_this_field'),
            ]);
        }
        if (($character->rosterClassProgress()[$class->id]['level'] ?? null) === 0) {
            throw ValidationException::withMessages([
                'character_class_id' => __('errors.selected_class_and_phantom_job_values_must_be_available_to_the_character'),
            ]);
        }
        $value = $class->only(['id', 'name', 'role', 'shorthand']);
        $values[$field['key']] = ($field['type'] ?? '') === 'multi_select' ? [$value] : $value;

        return $values;
    }
}
