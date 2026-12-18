<?php

namespace App\Support;

use Illuminate\Support\Str;

final class RaidPositionRoles
{
    private const ROLES = [
        'mt' => 'tank', 'ot' => 'tank',
        'h1' => 'healer', 'h2' => 'healer',
        'm1' => 'melee dps', 'm2' => 'melee dps',
        'r1' => 'physical ranged dps', 'r2' => 'magic ranged dps',
    ];

    private const ALIASES = [
        'main_tank' => 'mt', 'off_tank' => 'ot', 'healer_1' => 'h1', 'healer_2' => 'h2',
        'd1' => 'm1', 'd2' => 'm2', 'd3' => 'r1', 'd4' => 'r2',
        'dps_1_melee_1' => 'm1', 'dps_2_melee_2' => 'm2',
        'dps_3_phys_ranged' => 'r1', 'dps_3_physical_ranged' => 'r1',
        'dps_4_magic_ranged' => 'r2', 'dps_4_magical_ranged' => 'r2',
    ];

    public static function isPositionField(array $field): bool
    {
        return ($field['source'] ?? '') === 'raid_positions' || (($field['source'] ?? '') === 'static_options'
            && Str::contains(strtolower(($field['key'] ?? '').' '.($field['label']['en'] ?? '')), 'position'));
    }

    public static function code(string $value): string
    {
        $key = Str::slug($value, '_');

        return self::ALIASES[$key] ?? $key;
    }

    public static function forOption(array $option): ?string
    {
        return self::ROLES[self::code($option['key'])] ?? self::ROLES[self::code($option['label']['en'] ?? '')] ?? null;
    }

    public static function codesForHint(string $hint): array
    {
        $codes = array_keys(array_filter(self::ROLES, fn (string $role) => $role === $hint || ($hint === 'dps' && str_ends_with($role, 'dps'))));

        return $codes ?: [self::code($hint)];
    }
}
