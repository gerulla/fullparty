<?php

namespace App\Support;

use App\Models\UserHomeProfile;

final class ProfileAchievementPreview
{
    public const SHOWCASE_LIMIT = 3;

    // Sample progress until the participation and award rules are implemented.
    public const CATALOG = [
        'reliable-raider' => ['type' => 'personal', 'current' => 25, 'target' => 25, 'earned_on' => '2026-11-12'],
        'party-starter' => ['type' => 'group', 'current' => 6, 'target' => 10],
        'helping-hand' => ['type' => 'personal', 'current' => 2, 'target' => 10],
        'tower-regular' => ['type' => 'activity', 'current' => 8, 'target' => 15],
        'delubrum-veteran' => ['type' => 'activity', 'current' => 3, 'target' => 5],
        'familiar-faces' => ['type' => 'group', 'current' => 12, 'target' => 12, 'earned_on' => '2026-11-08'],
    ];

    public static function forProfile(?UserHomeProfile $profile): array
    {
        return [
            'catalog' => self::CATALOG,
            'showcase' => $profile?->featured_achievement_keys ?? array_slice(array_keys(self::CATALOG), 0, self::SHOWCASE_LIMIT),
            'limit' => self::SHOWCASE_LIMIT,
        ];
    }
}
