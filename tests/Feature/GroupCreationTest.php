<?php

use App\Http\Requests\GroupDetailsRequest;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function validCreateGroupPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Static Full Party',
        'description' => 'A fixed roster for weekly clears.',
        'datacenter' => 'Light',
        'join_mode' => Group::JOIN_MODE_INVITE_ONLY,
        'is_visible' => true,
        'slug' => 'staticfp',
        'group_type' => Group::TYPE_STATIC,
        'primary_focuses' => ['progression'],
        'experience_expectation' => 'mixed',
        'voice_expectation' => 'preferred',
        'preferred_languages' => ['en'],
        'tags' => [],
    ], $overrides);
}

it('creates an open static group with owner membership and default images', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('groups.store'), validCreateGroupPayload(['join_mode' => Group::JOIN_MODE_OPEN]))
        ->assertRedirect(route('groups.dashboard', 'staticfp'));

    $group = Group::query()->where('slug', 'staticfp')->firstOrFail();

    expect($group->group_type)->toBe(Group::TYPE_STATIC)
        ->and($group->join_mode)->toBe(Group::JOIN_MODE_OPEN)
        ->and($group->is_visible)->toBeTrue()
        ->and($group->profile_picture_url)->toContain('/storage/groups/generated-profiles/staticfp.')
        ->and($group->banner_image_url)->toContain('/storage/groups/generated-banners/staticfp.')
        ->and($group->memberships()
            ->where('user_id', $user->id)
            ->where('role', GroupMembership::ROLE_OWNER)
            ->exists())->toBeTrue();

    Storage::disk('public')->assertExists([
        str_replace('/storage/', '', parse_url($group->profile_picture_url, PHP_URL_PATH)),
        str_replace('/storage/', '', parse_url($group->banner_image_url, PHP_URL_PATH)),
    ]);
});

it('rejects invalid group details before creating any records', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('groups.index'))
        ->post(route('groups.store'), validCreateGroupPayload([
            'name' => 'Odd Group',
            'slug' => 'oddgroup',
            'join_mode' => Group::JOIN_MODE_APPLICATION,
            'description' => str_repeat('a', GroupDetailsRequest::DESCRIPTION_MAX_LENGTH + 1),
            'profile_picture' => UploadedFile::fake()->create('animated.gif', 64, 'image/gif'),
            'discord_invite_url' => 'https://example.com/not-a-discord-invite',
            'group_type' => 'raid-team',
        ]))
        ->assertRedirect(route('groups.index'))
        ->assertSessionHasErrors(['group_type', 'join_mode', 'description', 'profile_picture', 'discord_invite_url']);

    expect(Group::query()->where('slug', 'oddgroup')->exists())->toBeFalse();
});

it('stores discovery metadata and exposes inferred region on the group dashboard settings page', function () {
    Storage::fake('public');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('groups.store'), validCreateGroupPayload([
            'name' => 'Chaos Prog',
            'description' => 'Late night progression group.',
            'join_mode' => Group::JOIN_MODE_OPEN,
            'slug' => 'chaospro',
            'group_type' => Group::TYPE_COMMUNITY,
            'banner_image' => UploadedFile::fake()->image('banner.png', 1500, 500),
            'primary_focuses' => ['progression', 'mount_farming'],
            'experience_expectation' => 'mixed',
            'voice_expectation' => 'preferred',
            'preferred_languages' => ['en', 'ja'],
            'tags' => ['Late Night', 'late night', 'Blind Prog'],
            'active_timezone' => 'Etc/GMT+12',
            'active_days' => ['fri', 'sat'],
            'active_start_time' => '19:00',
            'active_end_time' => '04:30',
        ]))
        ->assertRedirect(route('groups.dashboard', 'chaospro'));

    $group = Group::query()->where('slug', 'chaospro')->firstOrFail();

    expect($group->banner_image_url)->not->toBeNull()
        ->and($group->banner_image_url)->toContain('/storage/groups/')
        ->and($group->primary_focuses)->toBe(['progression', 'mount_farming'])
        ->and($group->experience_expectation)->toBe('mixed')
        ->and($group->voice_expectation)->toBe('preferred')
        ->and($group->preferred_languages)->toBe(['en', 'ja'])
        ->and($group->tags)->toBe(['Late Night', 'Blind Prog'])
        ->and($group->active_timezone)->toBe('Etc/GMT+12')
        ->and($group->active_days)->toBe(['fri', 'sat'])
        ->and($group->active_start_time)->toBe('19:00')
        ->and($group->active_end_time)->toBe('04:30')
        ->and($group->inferredRegion())->toBe('EU');

    $this->actingAs($user)
        ->get(route('groups.dashboard.settings', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('group.banner_image_url', $group->banner_image_url)
            ->where('group.region', 'EU')
            ->where('group.active_timezone', 'Etc/GMT+12')
        );
});

it('validates discovery fields, reserved tags and incomplete schedules', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('groups.index'))
        ->post(route('groups.store'), validCreateGroupPayload([
            'active_start_time' => '19:00',
            'tags' => ['日本語', 'BEGINNER_FRIENDLY', 'voice-preferred', 'Light'],
            'primary_focuses' => [],
            'experience_expectation' => '',
            'voice_expectation' => '',
            'preferred_languages' => [],
        ]))
        ->assertRedirect(route('groups.index'))
        ->assertSessionHasErrors([
            'tags.0', 'tags.1', 'tags.2', 'tags.3',
            'active_timezone',
            'active_end_time',
            'primary_focuses',
            'experience_expectation',
            'voice_expectation',
            'preferred_languages',
        ]);
});
