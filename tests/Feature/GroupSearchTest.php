<?php

use App\Models\Activity;
use App\Models\FeaturedGroup;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('paginates filtered discovery results using the requested grid page size', function () {
    $user = User::factory()->create();
    Group::factory()->count(4)->open()->create([
        'name' => 'Matching Group',
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);
    Group::factory()->open()->create(['name' => 'Different Group']);
    Group::factory()->hidden()->create(['name' => 'Matching Group']);

    $firstPage = $this->actingAs($user)
        ->getJson(route('groups.search', ['query' => 'Matching', 'per_page' => 3]))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.per_page', 3)
        ->assertJsonPath('meta.total', 4)
        ->assertJsonPath('meta.last_page', 2);

    $secondPage = $this->getJson(route('groups.search', [
        'query' => 'Matching',
        'per_page' => 3,
        'page' => 2,
    ]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.per_page', 3);

    expect(array_intersect(
        array_column($firstPage->json('data'), 'id'),
        array_column($secondPage->json('data'), 'id'),
    ))->toBeEmpty();
});

it('shares only the users groups with avatars and membership roles for the group switcher', function () {
    $user = User::factory()->create();

    $ownedGroup = Group::factory()->open()->create([
        'owner_id' => $user->id,
        'name' => 'Owned Sidebar Group',
        'slug' => 'ownedsb',
        'profile_picture_url' => '/storage/groups/owned.png',
    ]);

    $adminGroup = Group::factory()->open()->create([
        'name' => 'Admin Sidebar Group',
        'slug' => 'adminsb',
        'profile_picture_url' => '/storage/groups/admin.png',
    ]);
    $adminGroup->memberships()->create([
        'user_id' => $user->id,
        'role' => GroupMembership::ROLE_ADMIN,
        'joined_at' => now(),
    ]);

    $memberGroup = Group::factory()->open()->create([
        'name' => 'Member Sidebar Group',
        'slug' => 'membersb',
    ]);
    $memberGroup->memberships()->create([
        'user_id' => $user->id,
        'role' => GroupMembership::ROLE_MEMBER,
        'joined_at' => now(),
    ]);

    $moderatorGroup = Group::factory()->open()->create([
        'name' => 'Moderator Sidebar Group', 'slug' => 'modsb', 'profile_picture_url' => null,
    ]);
    $moderatorGroup->memberships()->create([
        'user_id' => $user->id, 'role' => GroupMembership::ROLE_MODERATOR, 'joined_at' => now(),
    ]);
    $followedGroup = Group::factory()->open()->create(['name' => 'Followed but not joined']);
    $user->runListGroups()->attach($followedGroup->id);
    Group::factory()->hidden()->create(['name' => 'Another users private group']);

    $this->get(route('groups.dashboard', $ownedGroup))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.group_quick_links.my', [])
            ->where('navigation.group_quick_links.joined', []));

    $this->actingAs($user)
        ->get(route('groups.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard/Groups/Index')
            ->has('navigation.group_quick_links.my', 3)
            ->has('navigation.group_quick_links.joined', 1)
            ->where('navigation.group_quick_links.my.0.slug', 'adminsb')
            ->where('navigation.group_quick_links.my.0.role', 'admin')
            ->where('navigation.group_quick_links.my.0.profile_picture_url', '/storage/groups/admin.png')
            ->where('navigation.group_quick_links.my.1.slug', 'modsb')
            ->where('navigation.group_quick_links.my.1.role', 'moderator')
            ->where('navigation.group_quick_links.my.1.profile_picture_url', null)
            ->where('navigation.group_quick_links.my.2.slug', 'ownedsb')
            ->where('navigation.group_quick_links.my.2.role', 'owner')
            ->where('navigation.group_quick_links.my.2.profile_picture_url', '/storage/groups/owned.png')
            ->where('navigation.group_quick_links.my.2.href', route('groups.dashboard', $ownedGroup, false))
            ->where('navigation.group_quick_links.joined.0.slug', 'membersb')
            ->where('navigation.group_quick_links.joined.0.role', 'member')
        );
});

it('includes joined groups and sorts discovery by run activity visible to the viewer', function () {
    $this->travelTo(now()->startOfSecond());
    $user = User::factory()->create();

    $joined = Group::factory()->open()->withMember($user)->create([
        'name' => 'Joined Group',
        'slug' => 'joingrp',
        'group_type' => Group::TYPE_STATIC,
        'created_at' => now()->subMonth(),
        'updated_at' => now()->subWeek(),
    ]);
    $joined->memberships()->update(['joined_at' => now()->subWeek()]);
    $other = Group::factory()->open()->create(['group_type' => Group::TYPE_STATIC, 'created_at' => now()->subMonth(), 'updated_at' => now()->subDays(3)]);
    Activity::factory()->private()->for($joined)->create(['status' => Activity::STATUS_ASSIGNED, 'created_at' => now()->subDays(2), 'updated_at' => now()->subDay()]);
    Activity::factory()->private()->for($other)->create(['status' => Activity::STATUS_SCHEDULED, 'updated_at' => now()]);

    $this->actingAs($user)
        ->getJson(route('groups.search', [
            'group_type' => Group::TYPE_STATIC,
            'sort_by' => 'active_at_desc',
        ]))
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'joingrp')
        ->assertJsonPath('data.0.stats.upcoming_run_count', 1)
        ->assertJsonPath('data.1.stats.run_count', 0);
});

it('returns curated featured groups before active fallback groups', function () {
    Cache::flush();

    $user = User::factory()->create();
    $curated = Group::factory()->open()->create([
        'name' => 'Curated Group',
        'slug' => 'curated1',
        'description' => 'Ready for launch featuring.',
        'banner_image_url' => '/groups/curated.jpg',
        'primary_focuses' => ['progression'],
        'preferred_languages' => ['en'],
    ]);
    Group::factory()->open()->create([
        'name' => 'Fallback Group',
        'slug' => 'fallback',
        'description' => 'Active fallback option.',
        'banner_image_url' => '/groups/fallback.jpg',
        'primary_focuses' => ['farming'],
        'preferred_languages' => ['de'],
    ]);
    $hiddenCurated = Group::factory()->hidden()->create([
        'name' => 'Hidden Curated Group',
        'slug' => 'hiddenfg',
        'description' => 'Should not show.',
        'banner_image_url' => '/groups/hidden.jpg',
    ]);
    Group::factory()->open()->create([
        'name' => 'No Banner Group',
        'slug' => 'nobanner',
        'description' => 'Should not show in featured.',
        'banner_image_url' => null,
    ]);
    $old = now()->subYear();
    $dormant = Group::factory()->open()->create([
        'description' => 'Dormant', 'banner_image_url' => '/groups/dormant.jpg',
        'created_at' => $old, 'updated_at' => $old,
    ]);
    Activity::factory()->private()->for($dormant)->create(['updated_at' => now()]);
    Activity::factory()->for($dormant)->create([
        'is_public' => true, 'status' => Activity::STATUS_SCHEDULED, 'created_at' => $old, 'updated_at' => $old, 'starts_at' => now()->addMonth(),
    ]);

    FeaturedGroup::factory()->create([
        'group_id' => $curated->id,
        'priority' => 25,
    ]);
    FeaturedGroup::factory()->create([
        'group_id' => $hiddenCurated->id,
        'priority' => 100,
    ]);

    $this->actingAs($user)
        ->getJson(route('groups.featured'))
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'curated1')
        ->assertJsonFragment(['slug' => 'fallback'])
        ->assertJsonMissing(['slug' => $dormant->slug])
        ->assertJsonMissing(['slug' => 'hiddenfg'])
        ->assertJsonMissing(['slug' => 'nobanner']);
});

it('lets admins curate featured groups', function () {
    Cache::flush();

    $admin = User::factory()->create(['is_admin' => true]);
    $group = Group::factory()->open()->create([
        'name' => 'Admin Featured Group',
        'slug' => 'adminftr',
        'description' => 'Eligible admin curated group.',
        'banner_image_url' => '/groups/admin-featured.jpg',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('admin.featured-groups.index'))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.featured-groups.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/FeaturedGroups')
            ->has('groupOptions', 1)
            ->where('groupOptions.0.value', $group->id)
        );

    $this->actingAs($admin)
        ->post(route('admin.featured-groups.store'), [
            'group_id' => $group->id,
            'priority' => 42,
            'starts_at' => null,
            'ends_at' => null,
            'internal_note' => 'Launch partner.',
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'featured_group_created');

    $featuredGroup = FeaturedGroup::query()->sole();

    expect($featuredGroup->group_id)->toBe($group->id)
        ->and($featuredGroup->priority)->toBe(42)
        ->and($featuredGroup->internal_note)->toBe('Launch partner.');

    $this->actingAs($admin)
        ->put(route('admin.featured-groups.update', $featuredGroup), [
            'group_id' => $group->id,
            'priority' => 7,
            'starts_at' => null,
            'ends_at' => null,
            'internal_note' => null,
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'featured_group_updated');

    expect($featuredGroup->fresh()->priority)->toBe(7);

    $this->actingAs($admin)
        ->delete(route('admin.featured-groups.destroy', $featuredGroup))
        ->assertRedirect()
        ->assertSessionHas('success', 'featured_group_deleted');

    expect(FeaturedGroup::query()->count())->toBe(0);

    $hidden = Group::factory()->hidden()->create([
        'description' => 'Hidden groups are not eligible.',
        'banner_image_url' => '/groups/hidden.jpg',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.featured-groups.store'), [
            'group_id' => $hidden->id,
            'priority' => 1,
            'starts_at' => null,
            'ends_at' => null,
            'internal_note' => null,
        ])
        ->assertSessionHasErrors('group_id');
});

it('applies discovery filters to the group search results', function () {
    $user = User::factory()->create();

    $groups = Group::factory()->inviteOnly()->state([
        'group_type' => Group::TYPE_STATIC,
        'datacenter' => 'Light',
        'primary_focuses' => ['progression'],
        'experience_expectation' => 'hardcore',
        'voice_expectation' => 'required',
        'preferred_languages' => ['en'],
        'tags' => ['Late Night', 'Week 1'],
        'active_days' => ['fri'],
    ]);

    $groups->create(['name' => 'Night Prog']);
    $groups->create(['datacenter' => 'Aether']);
    $groups->create(['primary_focuses' => ['maps']]);
    $groups->create(['join_mode' => Group::JOIN_MODE_OPEN]);

    $this->actingAs($user)
        ->getJson(route('groups.search', [
            'group_type' => Group::TYPE_STATIC,
            'join_mode' => Group::JOIN_MODE_INVITE_ONLY,
            'experience_expectation' => 'hardcore',
            'region' => 'EU',
            'primary_focuses' => ['progression'],
            'voice_expectation' => 'required',
            'preferred_languages' => ['en'],
            'active_days' => ['fri'],
            'extra_tags' => 'late',
        ]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.name', 'Night Prog')
        ->assertJsonPath('data.0.region', 'EU');
});

it('rejects invalid discovery filters and oversized search payloads', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('groups.search', [
            'per_page' => 61,
            'join_mode' => Group::JOIN_MODE_APPLICATION,
            'query' => str_repeat('a', 256),
            'extra_tags' => str_repeat('b', 256),
            'preferred_languages' => ['en', 'de', 'fr', 'ja', 'en'],
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors([
            'per_page',
            'join_mode',
            'query',
            'extra_tags',
            'preferred_languages',
        ]);
});
