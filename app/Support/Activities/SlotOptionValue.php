<?php

namespace App\Support\Activities;

final class SlotOptionValue
{
    /** JSON stored on a roster slot after a host picks a catalog option. */
    public static function from(?string $source, ?array $option): ?array
    {
        if ($option === null) {
            return null;
        }

        $key = (string) $option['key'];
        $label = $option['label'] ?? null;
        $name = is_array($label) ? ($label['en'] ?? reset($label) ?: '') : (string) $label;

        return match ($source) {
            'character_classes' => [
                'id' => (int) $key, 'name' => $name, 'role' => $option['meta']['role'] ?? null,
                'shorthand' => $option['meta']['shorthand'] ?? null,
            ],
            'phantom_jobs' => ['id' => (int) $key, 'name' => $name],
            default => ['key' => $key, 'label' => $label],
        };
    }
}
