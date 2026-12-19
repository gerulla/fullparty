<?php

use App\Models\ActivityTag;
use App\Models\ActivityType;
use Database\Seeders\ProductionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('publishes the production encounter catalog with valid tags and application fields', function () {
    $this->seed(ProductionSeeder::class);

    $chaotic = ActivityType::query()
        ->where('slug', 'cloud-of-darkness-chaotic')
        ->with('currentPublishedVersion')
        ->firstOrFail();

    $applicationFieldKeys = collect($chaotic->currentPublishedVersion?->application_schema ?? [])
        ->pluck('key')
        ->filter()
        ->values()
        ->all();

    expect($applicationFieldKeys)->not->toContain('notes');
    expect(ActivityType::query()->where('slug', 'savage-raids')->doesntExist())->toBeTrue()
        ->and(ActivityType::query()
            ->where('slug', 'forked-tower')
            ->where('draft_difficulty', ActivityType::DIFFICULTY_EXPLORATION)
            ->whereHas('currentPublishedVersion', fn ($query) => $query->where('difficulty', ActivityType::DIFFICULTY_EXPLORATION))
            ->exists())->toBeTrue()
        ->and(ActivityTag::query()->where('name', 'M4S')->whereHas('activityTypes', fn ($query) => $query->where('slug', 'aac-light-heavyweight-m4-savage'))->exists())->toBeTrue()
        ->and(ActivityTag::query()->where('name', 'FRU')->whereHas('activityTypes', fn ($query) => $query->where('slug', 'futures-rewritten-ultimate'))->exists())->toBeTrue();
});
