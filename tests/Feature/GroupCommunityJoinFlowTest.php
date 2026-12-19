<?php

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\GroupInvite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('redirects root invite badges to the localized invite page', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
        'slug' => 'ftel',
        'group_type' => Group::TYPE_COMMUNITY,
    ]);

    expect($group->systemInvite?->token)->toBe('ftel');

    $this->get('/ftel')
        ->assertRedirect('/en/invite/ftel');

    $this->get('/notreal')->assertNotFound();
});

it('preserves bans and idempotent joining for open static groups', function () {
    $group = Group::factory()->open()->create(['group_type' => Group::TYPE_STATIC]);
    $member = User::factory()->create();
    $banned = User::factory()->create();
    $group->bans()->create(['user_id' => $banned->id, 'banned_by_user_id' => $group->owner_id]);

    $this->actingAs($banned)->post(route('groups.join', $group))->assertSessionHasErrors('error');
    expect($group->memberships()->where('user_id', $banned->id)->exists())->toBeFalse();

    $this->actingAs($member)->post(route('groups.join', $group))->assertRedirect(route('groups.dashboard', $group));
    $this->post(route('groups.join', $group))->assertSessionDoesntHaveErrors();
    expect($group->memberships()->where('user_id', $member->id)->count())->toBe(1)
        ->and(AuditLog::where('action', 'group.member.joined')->where('actor_user_id', $member->id)->count())->toBe(1);
});

it('does not allow direct joins for invite-only or application-based groups', function (bool $legacy) {
    $viewer = User::factory()->create();
    $group = $legacy ? Group::factory()->applicationBased()->create() : Group::factory()->inviteOnly()->create();

    expect($group->invites()->where('is_system', true)->exists())->toBeFalse();

    $this->actingAs($viewer)
        ->from(route('groups.index'))
        ->post(route('groups.join', $group))
        ->assertRedirect(route('groups.index'))
        ->assertSessionHasErrors('error');

    expect($group->memberships()->where('user_id', $viewer->id)->exists())->toBeFalse();
})->with([
    'invite-only' => false,
    'legacy application-based' => true,
]);

it('allows generated invites for static groups', function () {
    $owner = User::factory()->create();
    $viewer = User::factory()->create();
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'group_type' => Group::TYPE_STATIC,
        'join_mode' => Group::JOIN_MODE_INVITE_ONLY,
    ]);

    $this->actingAs($owner)->post(route('groups.invites.store', $group), ['max_uses' => '1e3'])
        ->assertSessionHasErrors('max_uses');
    expect($group->invites()->count())->toBe(0);

    $this->actingAs($owner)
        ->from(route('groups.dashboard.settings', $group))
        ->post(route('groups.invites.store', $group), [
            'max_uses' => null,
            'expires_at' => null,
        ])
        ->assertRedirect(route('groups.dashboard.settings', $group))
        ->assertSessionDoesntHaveErrors();

    $invite = $group->invites()->where('is_system', false)->firstOrFail();

    $this->get(route('groups.invites.show', $invite->token))
        ->assertOk();

    $this->actingAs($viewer)
        ->post(route('groups.invites.accept', $invite->token))
        ->assertRedirect(route('groups.dashboard', $group));

    expect($group->memberships()->where('user_id', $viewer->id)->exists())->toBeTrue()
        ->and($invite->fresh()->uses)->toBe(1);
});

it('returns users to an invitation after signing in', function () {
    $owner = User::factory()->create();
    $user = User::factory()->create(['password' => bcrypt('password')]);
    $group = Group::factory()->create(['owner_id' => $owner->id]);
    $invite = GroupInvite::query()->create([
        'group_id' => $group->id,
        'created_by' => $owner->id,
        'token' => 'returnhere',
        'is_system' => false,
    ]);
    $inviteUrl = route('groups.invites.show', $invite->token);

    $this->get(route('login', ['invite' => $invite->token]))
        ->assertOk()
        ->assertSessionHas('url.intended', $inviteUrl);

    $this->post(route('login.store'), [
        'login' => $user->email,
        'password' => 'password',
    ])->assertRedirect($inviteUrl);
});
