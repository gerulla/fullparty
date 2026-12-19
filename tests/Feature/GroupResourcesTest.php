<?php

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->group = Group::factory()->create();
    $this->group->features()->update(['resource_hub_enabled' => true]);
});

it('lets members read resources but denies management and creation', function () {
    $reader = route('groups.dashboard.resources.index', $this->group);
    $this->get($reader)->assertRedirect(route('login'));
    $member = User::factory()->create();
    $this->actingAs(User::factory()->create())->get($reader)->assertRedirect(route('groups.index'));
    $this->group->memberships()->create([
        'user_id' => $member->id,
        'role' => GroupMembership::ROLE_MEMBER,
        'joined_at' => now(),
    ]);

    $this->actingAs($member)->get($reader)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('reader.create_url', null)->where('resource.edit_url', null));
    $this->get(route('groups.dashboard.resources.manage', $this->group))->assertForbidden();
    $this->get(route('groups.dashboard.resources.create', $this->group))->assertForbidden();
    $this->group->update(['is_visible' => false]);
    $this->actingAs(User::factory()->create())->get($reader)->assertNotFound();
});

it('persists the resources toggle and gates both pages after disabling it', function () {
    $this->actingAs($this->group->owner)
        ->from(route('groups.dashboard.settings', $this->group))
        ->put(route('groups.dashboard.settings.update', $this->group), [
            'name' => $this->group->name,
            'description' => $this->group->description,
            'discord_invite_url' => $this->group->discord_invite_url,
            'datacenter' => $this->group->datacenter,
            'join_mode' => $this->group->join_mode,
            'is_visible' => $this->group->is_visible,
            'features' => ['resource_hub_enabled' => false],
        ])
        ->assertRedirect(route('groups.dashboard.settings', $this->group))
        ->assertSessionHasNoErrors();

    expect($this->group->fresh()->featureEnabled('resource_hub_enabled'))->toBeFalse()
        ->and($this->group->fresh()->featureEnabled('statistics_enabled'))->toBeTrue();

    $this->get(route('groups.dashboard.resources.index', $this->group))->assertNotFound();
    $this->get(route('groups.dashboard.resources.manage', $this->group))->assertNotFound();
});
