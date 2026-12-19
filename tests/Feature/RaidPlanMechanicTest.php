<?php

use App\Models\RaidPlan;
use App\Models\RaidPlanMechanic;
use App\Services\Planner\RaidPlanMechanicService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('rejects invalid random mechanic structures', function () {
    $service = app(RaidPlanMechanicService::class);
    $raidPlan = RaidPlan::factory()->create();
    $otherRaidPlan = RaidPlan::factory()->create();
    $fixedParent = RaidPlanMechanic::factory()->for($raidPlan)->create();
    $foreignRandomSet = RaidPlanMechanic::factory()
        ->for($otherRaidPlan)
        ->randomSet()
        ->create();
    $randomSet = RaidPlanMechanic::factory()
        ->for($raidPlan)
        ->randomSet()
        ->create();

    expect(fn () => $service->create($raidPlan, [
        'name' => 'Invalid Parent',
        'parent_id' => $fixedParent->id,
    ]))->toThrow(ValidationException::class)
        ->and(fn () => $service->create($raidPlan, [
            'name' => 'Foreign Parent',
            'parent_id' => $foreignRandomSet->id,
        ]))->toThrow(ValidationException::class)
        ->and(fn () => $service->create($raidPlan, [
            'name' => 'Nested Random Set',
            'type' => RaidPlanMechanic::TYPE_RANDOM_SET,
            'parent_id' => $randomSet->id,
        ]))->toThrow(ValidationException::class);
});
