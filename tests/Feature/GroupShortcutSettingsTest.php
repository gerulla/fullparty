<?php

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\GroupQuickCreateShortcut;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('restricts shortcut changes to admins and preserves the chosen order', function () {
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $group = Group::factory()->create(['owner_id' => $owner->id]);
    $group->memberships()->create([
        'user_id' => $admin->id,
        'role' => GroupMembership::ROLE_ADMIN,
        'joined_at' => now(),
    ]);

    $moderator = User::factory()->create();
    $group->memberships()->create(['user_id' => $moderator->id, 'role' => GroupMembership::ROLE_MODERATOR]);
    $url = route('groups.dashboard.shortcuts.update', $group);
    $payload = ['shortcuts' => [
        ['time' => '19:30', 'time_mode' => GroupQuickCreateShortcut::TIME_MODE_LOCAL],
        ['time' => '21:00', 'time_mode' => GroupQuickCreateShortcut::TIME_MODE_SERVER],
    ]];

    $this->actingAs($moderator)->put($url, $payload)->assertForbidden();
    $this->actingAs($admin)->put($url, ['shortcuts' => array_fill(0, 2, $payload['shortcuts'][0])])
        ->assertSessionHasErrors('shortcuts');
    expect($group->quickCreateShortcuts()->exists())->toBeFalse();
    $times = array_map(fn (int $hour) => ['time' => $hour.':00', 'time_mode' => 'server'], range(17, 22));
    $this->put($url, ['shortcuts' => $times])->assertSessionHasErrors('shortcuts');
    $this->put($url, $payload)->assertRedirect();

    expect($group->quickCreateShortcuts()->count())->toBe(2);

    $first = $group->quickCreateShortcuts()->firstOrFail();
    $second = $group->quickCreateShortcuts()->skip(1)->firstOrFail();

    expect($first->time_of_day)->toBe('19:30')
        ->and($first->time_mode)->toBe(GroupQuickCreateShortcut::TIME_MODE_LOCAL)
        ->and($first->sort_order)->toBe(0)
        ->and($second->time_of_day)->toBe('21:00')
        ->and($second->time_mode)->toBe(GroupQuickCreateShortcut::TIME_MODE_SERVER)
        ->and($second->sort_order)->toBe(1);

    $this->get(route('groups.dashboard.activities.index', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('quickCreateShortcuts', 2)
            ->where('quickCreateShortcuts.0.time', '19:30')
            ->where('quickCreateShortcuts.0.time_mode', GroupQuickCreateShortcut::TIME_MODE_LOCAL)
            ->where('quickCreateShortcuts.1.time', '21:00'));
});
