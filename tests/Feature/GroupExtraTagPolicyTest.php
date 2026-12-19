<?php

use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('enforces tag filtering when updating discovery settings', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->for($owner, 'owner')->create(['tags' => ['Weekend Raids']]);

    $this->actingAs($owner)
        ->put(route('groups.dashboard.discovery-settings.update', $group), ['tags' => ['Voice Preferred']])
        ->assertSessionHasErrors(['tags.0' => __('groups.common.validation.tag_covered_by_field')]);

    expect($group->fresh()->tags)->toBe(['Weekend Raids']);

    $this->put(route('groups.dashboard.discovery-settings.update', $group), [
        'tags' => ['English Learners', 'Beginner Raid Nights'],
    ])->assertSessionHasNoErrors();

    expect($group->fresh()->tags)->toBe(['English Learners', 'Beginner Raid Nights']);
});
