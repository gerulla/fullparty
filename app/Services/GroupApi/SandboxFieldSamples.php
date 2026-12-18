<?php

namespace App\Services\GroupApi;

use App\Support\Activities\SlotOptionValue;
use App\Support\RaidPositionRoles;

/** Reconstruct one applicant's answers and slot values from the same seeded choices. */
final readonly class SandboxFieldSamples
{
    public function __construct(
        private array $pools,
        private int $seed,
        private int $index,
        private string $position,
        private ?string $classHint,
        private ?string $party,
    ) {}

    public function answers(array $questions): array
    {
        $answers = [];
        foreach ($questions as $offset => $question) {
            $type = $question['type'] ?? 'text';
            $empty = ! ($question['required'] ?? false) && $this->index > 0 && ($this->index + $offset) % 4 === 0;
            $answers[] = [
                'key' => $question['key'], 'label' => (object) ($question['label'] ?? ['en' => $question['key']]),
                'type' => $type, 'source' => $question['source'] ?? null,
                'value' => $empty
                    ? (in_array($type, ['multi_select', 'holster_pair_list'], true) ? [] : null)
                    : $this->value($question, false),
            ];
        }

        return $answers;
    }

    public function slotFields(array $fields): array
    {
        return array_map(fn ($field) => [
            'key' => $field['key'], 'type' => $field['type'] ?? 'text', 'source' => $field['source'] ?? null,
            'value' => $this->value($field, true),
        ], $fields);
    }

    private function value(array $field, bool $slot): mixed
    {
        $variant = $this->seed + $this->index + crc32($field['key']);

        return match ($field['type'] ?? 'text') {
            'single_select', 'multi_select' => $this->selection($field, $slot),
            'holster_pair', 'holster_pair_list' => $this->holster($slot),
            'boolean' => (bool) ($variant % 2),
            'number' => $this->number($field, $variant),
            'url' => 'https://example.com/run-preparation/'.($this->index + 1),
            'textarea' => ['I have cleared this encounter and can help with callouts.', 'I have practiced the opening and watched the guide.', 'Happy to switch roles if the party needs it.'][$variant % 3],
            default => ['First clear', 'Practiced with my group', 'Several clears'][$variant % 3],
        };
    }

    private function number(array $field, int $variant): int|string
    {
        if (! isset($field['integer_range'])) {
            // Unbounded number inputs submit strings. Bounded integers are cast on submission.
            return (string) ($variant % 11);
        }
        [$min, $max] = $field['integer_range'];

        return $this->index === 0 ? $min : $min + $variant % ($max - $min + 1);
    }

    private function selection(array $field, bool $slot): mixed
    {
        $source = $field['source'] ?? '';
        $multiple = $field['type'] === 'multi_select';
        if (! $slot && ($field['accepts_any'] ?? false) && $this->index % 11 === 7) {
            return $multiple ? ['any'] : 'any';
        }

        $options = $field['options'] ?? $this->pools[$source] ?? [];
        $options = array_values(array_filter($options, fn ($option) => $option['key'] !== 'any')) ?: $options;
        if (! $options) {
            return $multiple ? [] : null;
        }

        $role = RaidPositionRoles::forOption(['key' => $this->position]);
        $preferred = match (true) {
            $source === 'character_classes' => array_filter($options, fn ($option) => $this->classHint
                ? strcasecmp($option['meta']['shorthand'] ?? '', $this->classHint) === 0
                : ($option['meta']['role'] ?? '') === $role),
            RaidPositionRoles::isPositionField($field) => array_filter($options, fn ($option) => RaidPositionRoles::code($option['key']) === $this->position),
            $this->party !== null && str_contains($field['key'], 'party') => array_filter($options, fn ($option) => $option['key'] === $this->party),
            default => [],
        };
        $candidates = $preferred ? array_values($preferred) : $options;
        $variant = $this->seed + $this->index;
        $first = $candidates[$variant % count($candidates)];
        $chosen = [$first];
        if ($multiple && count($options) > 1 && $variant % 3 !== 0) {
            $other = array_values(array_filter($options, fn ($option) => $option['key'] !== $first['key']));
            if ($other) {
                $chosen[] = $other[$variant % count($other)];
            }
        }

        if ($slot) {
            $values = array_map(fn ($option) => SlotOptionValue::from($source, $option), $chosen);

            return count($values) === 1 ? $values[0] : $values;
        }

        return $multiple ? array_column($chosen, 'key') : $first['key'];
    }

    private function holster(bool $slot): array
    {
        $standalone = ($this->seed + $this->index) % 2 === 0;
        $pair = ['prepop_id' => $standalone ? 3 : 1, 'refill_id' => $standalone ? null : 2];
        if ($slot) {
            return $pair + ['prepop_label' => ['en' => $standalone ? 'Standalone kit' : 'Opening kit'],
                'refill_label' => $standalone ? null : ['en' => 'Refill kit']];
        }

        return [$pair];
    }

    /** Fallbacks for fresh installations without reference seeds, and the fictional group's holsters. */
    public static function fallbackOptions(string $source): array
    {
        $rows = match ($source) {
            'character_classes' => [
                [21, 'Warrior', 'WAR', 'tank'], [24, 'White Mage', 'WHM', 'healer'], [22, 'Dragoon', 'DRG', 'melee dps'],
                [23, 'Bard', 'BRD', 'physical ranged dps'], [25, 'Black Mage', 'BLM', 'magic ranged dps'],
            ],
            'raid_positions' => [['mt', 'Main Tank'], ['ot', 'Off Tank'], ['h1', 'Healer 1'], ['h2', 'Healer 2'],
                ['m1', 'Melee 1'], ['m2', 'Melee 2'], ['r1', 'Physical Ranged'], ['r2', 'Magical Ranged']],
            'phantom_jobs' => [[1, 'Phantom Bard'], [2, 'Phantom Ranger'], [3, 'Phantom Thief']],
            'bozja_holsters' => [[1, 'Opening kit'], [2, 'Refill kit'], [3, 'Standalone kit']],
            default => [[1, 'Sample item A'], [2, 'Sample item B']],
        };

        return array_map(static fn ($row) => [
            'key' => (string) $row[0], 'label' => ['en' => $row[1]],
            'meta' => isset($row[2]) ? ['shorthand' => $row[2], 'role' => $row[3]] : [],
        ], $rows);
    }
}
