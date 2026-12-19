<?php

use App\Models\CalculatorAction;
use App\Models\CalculatorBuff;
use App\Models\CalculatorPotion;
use App\Models\CalculatorTrait;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('imports localized calculator data and serves it in the catalog', function () {
    $public = Storage::fake('calculator');
    foreach ([
        'Tank/Warrior/Abilities/Heavy Swing',
        'Tank/Warrior/Traits/Tank Mastery',
        'Buffs/Technical Finish',
        'Potions/Grade 1 Gemdraught of Dexterity',
    ] as $folder) {
        $path = 'CalculatorData/'.$folder;
        File::copyDirectory(public_path($path), $public->path($path));
    }
    app()->usePublicPath($public->path(''));
    $this->artisan('calculator:import-data')->assertSuccessful();

    $heavySwing = CalculatorAction::query()
        ->where('source_id', 31)
        ->where('job_abbreviation', 'WAR')
        ->sole();

    expect($heavySwing->name)->toBe('Heavy Swing')
        ->and($heavySwing->key)->toBe('ability:tank:21:31')
        ->and($heavySwing->icon_url)->toBe('/CalculatorData/Tank/Warrior/Abilities/Heavy%20Swing/icon.png')
        ->and($heavySwing->action_category_name)->toBe('Weaponskill')
        ->and($heavySwing->timing_recast_seconds)->toBe(2.5)
        ->and($heavySwing->targeting_hostile)->toBeTrue()
        ->and($heavySwing->metadata_is_player_action)->toBeTrue()
        ->and($heavySwing->name_translations['ja'])->not->toBeEmpty();

    $tankMastery = CalculatorTrait::query()
        ->where('source_id', 318)
        ->where('job_abbreviation', 'WAR')
        ->sole();

    expect($tankMastery->name)->toBe('Tank Mastery')
        ->and($tankMastery->key)->toBe('trait:tank:21:318')
        ->and($tankMastery->icon_url)->toBe('/CalculatorData/Tank/Warrior/Traits/Tank%20Mastery/icon.png')
        ->and($tankMastery->value)->toBe(-20)
        ->and($tankMastery->localizedName('fr'))->not->toBeEmpty();

    $technicalFinish = CalculatorBuff::query()
        ->where('source_id', 2050)
        ->sole();

    expect($technicalFinish->name)->toBe('Technical Finish')
        ->and($technicalFinish->key)->toBe('combat_status:2050')
        ->and($technicalFinish->classification)->toBe('buff')
        ->and($technicalFinish->parameter_modifier)->toBe(-10)
        ->and($technicalFinish->can_remove_manually)->toBeTrue()
        ->and($technicalFinish->source_abilities)->not->toBeEmpty()
        ->and($technicalFinish->localizedName('ja'))->not->toBeEmpty();

    $dexterityPotion = CalculatorPotion::query()
        ->where('source_id', 44158)
        ->sole();

    expect($dexterityPotion->name)->toBe('Grade 1 Gemdraught of Dexterity')
        ->and($dexterityPotion->key)->toBe('combat_potion:44158')
        ->and($dexterityPotion->icon_url)->toBe('/CalculatorData/Potions/Grade%201%20Gemdraught%20of%20Dexterity/icon.png')
        ->and($dexterityPotion->item_level)->toBe(690)
        ->and($dexterityPotion->use_duration_seconds)->toBe(30)
        ->and($dexterityPotion->primary_stat_name)->toBe('Dexterity')
        ->and($dexterityPotion->primary_stat_normal_value)->toBe(8)
        ->and($dexterityPotion->primary_stat_high_quality_cap)->toBe(351)
        ->and($dexterityPotion->localizedPrimaryStatName('fr'))->not->toBeEmpty();

    $admin = User::factory()->admin()->create();

    $catalog = $this->actingAs($admin)
        ->get(route('calculator.catalog', ['locale' => 'en']))
        ->assertOk()
        ->json();

    $warrior = collect($catalog['jobs'])
        ->firstWhere('abbreviation', 'WAR');
    $catalogHeavySwing = collect($warrior['actions'])
        ->firstWhere('sourceId', 31);

    expect($warrior['classIconPath'])->toBe('/CalculatorData/Tank/Warrior/class-icon.png')
        ->and($catalogHeavySwing['id'])->toBe($heavySwing->id)
        ->and($catalogHeavySwing['detailUrl'])->toBe('/actions/'.$heavySwing->id)
        ->and($catalogHeavySwing['actionCategory'])->toBe('Weaponskill');

    $this->actingAs($admin)
        ->get(route('calculator.actions.show', [
            'calculatorAction' => $heavySwing,
            'locale' => 'fr',
        ]))
        ->assertOk()
        ->assertJsonPath('id', $heavySwing->id)
        ->assertJsonPath('source_id', 31)
        ->assertJsonPath('action_category.name', 'Weaponskill')
        ->assertJsonPath('timing.recast_seconds', 2.5)
        ->assertJsonPath('range.target_yalms', -1)
        ->assertJsonPath('job.abbreviation', 'WAR');

    $this->actingAs($admin)
        ->get(route('calculator.traits.show', [
            'calculatorTrait' => $tankMastery,
            'locale' => 'ja',
        ]))
        ->assertOk()
        ->assertJsonPath('id', $tankMastery->id)
        ->assertJsonPath('source_id', 318)
        ->assertJsonPath('job.abbreviation', 'WAR')
        ->assertJsonPath('value', -20);

    $this->artisan('calculator:import-data', ['--path' => public_path('CalculatorData/Buffs')])->assertSuccessful();
    expect($technicalFinish->fresh()->is_active)->toBeTrue()
        ->and($heavySwing->fresh()->is_active)->toBeFalse()
        ->and($tankMastery->fresh()->is_active)->toBeFalse()
        ->and($dexterityPotion->fresh()->is_active)->toBeFalse();
});
