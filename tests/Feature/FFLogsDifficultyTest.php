<?php

use App\Models\ActivityType;
use App\Models\ActivityTypeVersion;
use App\Support\FFLogsDifficulty;

it('distinguishes savage, DRS and normal FF Logs difficulties', function () {
    $version = new ActivityTypeVersion(['difficulty' => ActivityType::DIFFICULTY_SAVAGE, 'fflogs_zone_id' => 44]);
    expect(FFLogsDifficulty::forActivityTypeVersion($version))->toBe(FFLogsDifficulty::HIGH_END);

    $version->fill(['difficulty' => ActivityType::DIFFICULTY_EXPLORATION, 'fflogs_zone_id' => FFLogsDifficulty::DELUBRUM_REGINAE_SAVAGE_ZONE_ID]);
    expect(FFLogsDifficulty::forActivityTypeVersion($version))->toBe(FFLogsDifficulty::DELUBRUM_REGINAE_SAVAGE);

    $version->fill(['difficulty' => ActivityType::DIFFICULTY_NORMAL, 'fflogs_zone_id' => 69]);
    expect(FFLogsDifficulty::forActivityTypeVersion($version))->toBeNull();
});
