<?php

use App\Models\Group;
use App\Models\User;
use App\Services\Groups\PopularGroupTags;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('ranks tags by distinct visible groups and merges case and whitespace differences', function () {
    $owner = User::factory()->create();
    Group::factory()->for($owner, 'owner')->create(['tags' => [' Weekend Raids ', 'WEEKEND RAIDS', 'Blind Prog', 'English', 'Voice Preferred', 'Progression', 'Reclears', 'Beginner Friendly', '', null, str_repeat('x', 51)]]);
    Group::factory()->for($owner, 'owner')->create(['tags' => ['weekend raids', 'Late Night']]);
    Group::factory()->for($owner, 'owner')->create(['tags' => ['late night']]);
    Group::factory()->for($owner, 'owner')->hidden()->create(['tags' => ['Hidden Tag', 'Blind Prog']]);

    expect(app(PopularGroupTags::class)->suggestions())->toBe(['Late Night', 'Weekend Raids', 'Blind Prog']);
});
