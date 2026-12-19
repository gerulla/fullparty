<?php

use App\Models\BozjaHolster;
use App\Models\Group;
use App\Services\Groups\BozjaHolsterPairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('accepts any holster only as a standalone choice', function () {
    $group = Group::factory()->create();
    $service = app(BozjaHolsterPairService::class);
    expect($service->validateApplicationPairs(['any'], $group->id, 'answers.holsters'))->toBe(['any'])
        ->and($service->filterRememberedPairs(['any'], $group->id))->toBe(['any'])
        ->and($service->normalizePair(['prepop_id' => 'any', 'refill_id' => null]))->toBeNull();
    expect(fn () => $service->validateApplicationPairs(['any', ['prepop_id' => 1]], $group->id, 'answers.holsters'))
        ->toThrow(ValidationException::class);
});

it('requires a refill as soon as the pre-pop has an active one', function () {
    $group = Group::factory()->create();
    $prepop = BozjaHolster::create(['group_id' => $group->id, 'name' => ['en' => 'Standalone tank']]);
    $refill = BozjaHolster::create([
        'group_id' => $group->id, 'type' => 'refill', 'parent_holster_id' => $prepop->id, 'is_active' => false,
    ]);
    $service = app(BozjaHolsterPairService::class);
    $value = [['prepop_id' => (string) $prepop->id, 'refill_id' => '']];
    $expected = [['prepop_id' => $prepop->id, 'refill_id' => null]];
    expect($service->validateApplicationPairs($value, $group->id, 'answers.holsters'))->toBe($expected)
        ->and($service->filterRememberedPairs($expected, $group->id))->toBe($expected)
        ->and($service->normalizePair(['prepop_id' => $prepop->id, 'refill_id' => 'wrong']))->toBeNull();

    $refill->update(['is_active' => true]);
    expect(fn () => $service->validateApplicationPairs($value, $group->id, 'answers.holsters'))->toThrow(ValidationException::class);
    expect($service->pairIsAvailableInOptions($expected[0], BozjaHolster::schemaOptionsForGroup($group->id)))->toBeFalse();
});

it('rejects duplicate selections and holsters from other groups', function () {
    $group = Group::factory()->create();
    $prepop = BozjaHolster::create(['group_id' => $group->id]);
    $pair = ['prepop_id' => $prepop->id, 'refill_id' => null];
    $service = app(BozjaHolsterPairService::class);
    expect(fn () => $service->validateApplicationPairs([$pair, $pair], $group->id, 'answers.holsters'))
        ->toThrow(ValidationException::class);
    expect(fn () => $service->validateApplicationPairs([$pair], Group::factory()->create()->id, 'answers.holsters'))
        ->toThrow(ValidationException::class);
});
