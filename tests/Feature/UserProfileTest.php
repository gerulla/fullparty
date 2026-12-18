<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Activity;
use App\Models\Character;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use App\Services\ManagedImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('renders the participant homepage separately from the users profile', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard', ['locale' => 'de']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('V2/Home'));
});

it('opens an owner-only profile with no featured groups and deferred participation and run history', function () {
    $user = User::factory()->create(['public_profile' => false, 'platforms' => ['xbox']]);
    $user->homeProfile()->create(['description' => 'Ready for the next run.']);
    $this->actingAs($user)->postJson(route('profile.setup.celebration', $user))
        ->assertExactJson(['completed' => false, 'play' => false]);

    $this->actingAs($user)
        ->get(route('profile.show', ['user' => $user->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Profile/Show')
            ->where('profile.id', $user->id)
            ->where('profile.platforms', ['xbox'])
            ->where('profile.home_profile.description', 'Ready for the next run.')
            ->missing('achievements')
            ->missing('auth.user.show_profile_achievements')
            ->where('featuredGroups', [])
            ->loadDeferredProps('default', fn (Assert $page) => $page
                ->has('weeklyParticipation', 14)
                ->where('runHistory.data', [])));
});

it('lets guests read public profiles while keeping owner actions behind sign-in and verification', function () {
    $user = User::factory()->unverified()->create(['platforms' => ['pc', 'ps5']]);
    $url = route('profile.show', ['user' => $user->id]);

    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Profile/Public')
        ->where('platforms', ['pc', 'ps5'])
        ->missing('profile')->missing('homeAccountCompletion')->missing('achievements')->has('featuredGroups')
        ->loadDeferredProps('default', fn (Assert $page) => $page->has('weeklyParticipation', 14)->where('runHistory.data', [])));
    $this->get(route('profile.groups', $user))->assertRedirect(route('login'));
    $this->actingAs($user)->get($url)->assertRedirect(route('verification.notice'));
});

it('returns visitors to a signed-in-only profile after login and respects later privacy changes', function () {
    $owner = User::factory()->create(['profile_visibility' => User::PROFILE_SIGNED_IN]);
    $viewer = User::factory()->create();
    $url = route('profile.show', $owner);
    $this->get($url)->assertRedirect(route('login'))->assertSessionHas('url.intended', $url);
    $this->getJson(route('profile.runs', $owner))->assertNotFound();
    $this->post(route('login.store'), ['login' => $viewer->email, 'password' => 'password'])->assertRedirect($url);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Profile/Public')->missing('profile')->missing('achievements'));
    $owner->update(['profile_visibility' => User::PROFILE_PRIVATE]);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Profile/Private')->missing('name'));
    $this->getJson(route('profile.runs', $owner))->assertNotFound();
});

it('shows the private profile screen without sending owner details, including on partial visits', function (bool $deferred) {
    $owner = User::factory()->create(['public_profile' => false]);
    $viewer = User::factory()->create();
    $headers = $deferred ? [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()) ?? '',
        'X-Inertia-Partial-Component' => 'Profile/Show',
        'X-Inertia-Partial-Data' => 'profile,homeBannerDetails,homeActivityOverview,homeAccountCompletion',
    ] : [];

    if ($deferred) {
        $this->actingAs($viewer);
    }
    $response = $this->get(route('profile.show', $owner), $headers)->assertOk();
    $page = $deferred ? $response->json() : $response->viewData('page');
    expect(data_get($page, 'component'))->toBe('Profile/Private');
    $ownerProps = ['profile', 'homeBanner', 'homeProfileOptions', 'homeBannerDetails', 'homeActivityOverview',
        'homeAccountCompletion', 'setupComplete', 'character', 'featuredGroups', 'achievements', 'weeklyParticipation', 'runHistory'];
    expect(array_intersect($ownerProps, array_keys((array) data_get($page, 'props'))))->toBe([]);
})->with([true, false]);

it('respects character privacy on public profiles and keeps removed accounts unavailable', function () {
    $owner = User::factory()->create(['public_profile' => true, 'public_characters' => false]);
    $character = Character::factory()->primary()->create(['user_id' => $owner->id]);
    $url = route('profile.show', $owner);
    $this->actingAs(User::factory()->create())->get($url)->assertInertia(fn (Assert $page) => $page
        ->component('Profile/Public')->where('name', $owner->name)->where('character', null)
        ->where('setupComplete', false)->missing('profile')->missing('homeAccountCompletion')->missing('runHistory'));
    $owner->update(['public_characters' => true]);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('character.name', $character->name));
    $owner->forceFill(['banned_at' => now()])->save();
    $this->get($url)->assertNotFound();
    $owner->forceFill(['banned_at' => null])->save();
    $owner->update(['public_profile' => false, 'name' => 'Deleted User #'.$owner->id, 'email' => 'deleted-user-'.$owner->id.'-test@deleted.fullparty.local']);
    $this->get(route('profile.show', $owner))->assertNotFound();
});

it('rejects edits through another users profile URL without changing either profile', function () {
    $owner = User::factory()->create();
    $viewer = User::factory()->create();
    $owner->homeProfile()->create(['description' => 'Owner profile.']);
    $viewer->homeProfile()->create(['description' => 'Viewer profile.']);
    $this->mock(ManagedImageStorage::class)->shouldNotReceive('uploadImageIfPresent');

    $this->actingAs($viewer)
        ->put(route('profile.update', ['user' => $owner->id]), ['description' => 'Changed'])
        ->assertNotFound();
    $this->postJson(route('profile.setup.celebration', $owner))->assertNotFound();

    expect($owner->fresh()->homeProfile->description)->toBe('Owner profile.')
        ->and($viewer->fresh()->homeProfile->description)->toBe('Viewer profile.');
});

it('saves the owners customization and returns to their profile', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $url = route('profile.show', ['user' => $user->id]);

    $this->actingAs($user)
        ->from($url)
        ->put(route('profile.update', ['user' => $user->id]), [
            'description' => 'My new biography.',
            'profile_picture' => UploadedFile::fake()->image('portrait.jpg'),
            'background_image' => UploadedFile::fake()->image('cover.jpg'),
        ])
        ->assertRedirect($url)
        ->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->homeProfile->description)->toBe('My new biography.')
        ->and($user->avatar_url)->toContain('/storage/users/')
        ->and($user->homeProfile->background_image_url)->toContain('/storage/home-profiles/');
});

it('persists only catalog entries in the owners achievement showcase', function () {
    $user = User::factory()->create();
    $url = route('profile.showcase.update', ['user' => $user]);
    $this->actingAs($user)->putJson($url, ['showcase' => ['reliable-raider']])->assertNotFound();

    config(['app.profile_achievements_enabled' => true]);
    $this->actingAs(User::factory()->create())->putJson($url, ['showcase' => []])->assertNotFound();
    $this->actingAs($user)->putJson($url, ['showcase' => ['unknown']])->assertJsonValidationErrors('showcase.0');
    $keys = ['delubrum-veteran', 'reliable-raider'];
    $this->put($url, ['showcase' => $keys])->assertSessionHasNoErrors();
    $this->get(route('profile.show', $user))->assertInertia(fn (Assert $page) => $page->where('achievements.showcase', $keys));
    $this->put($url, ['showcase' => []])->assertSessionHasNoErrors();
    expect($user->fresh()->homeProfile->featured_achievement_keys)->toBe([]);
});

it('localizes profile links without a locale prefix', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['locale' => 'fr'])
        ->get('/profile/'.$user->id)
        ->assertRedirect('/fr/profile/'.$user->id);
});

it('features up to two current groups only for the profile owner', function () {
    $user = User::factory()->create();
    $owned = Group::factory()->inviteOnly()->create(['owner_id' => $user->id]);
    $joined = Group::factory()->open()->create();
    $other = Group::factory()->create();
    $membership = $joined->memberships()->create(['user_id' => $user->id, 'role' => GroupMembership::ROLE_MODERATOR, 'joined_at' => now()]);
    $url = route('profile.groups.update', ['user' => $user]);

    $this->actingAs($other->owner)->putJson($url, ['groups' => []])->assertNotFound();
    $this->actingAs($user)->putJson($url, ['groups' => [$owned->id, $joined->id, $other->id]])->assertJsonValidationErrors('groups');
    $this->putJson($url, ['groups' => [$other->id]])->assertJsonValidationErrors('groups');
    $this->put($url, ['groups' => [$joined->id, $owned->id]])->assertSessionHasNoErrors();
    $profile = route('profile.show', ['user' => $user]);
    $this->get($profile)->assertInertia(fn (Assert $page) => $page->has('featuredGroups', 2)
        ->where('featuredGroups.0.role', 'moderator')->where('featuredGroups.1.role', 'owner'));
    $owned->features()->updateOrCreate([], ['resource_hub_enabled' => true]);
    $viewer = $other->owner;
    $this->actingAs($viewer)->get($profile)->assertInertia(fn (Assert $page) => $page->has('featuredGroups', 2)
        ->where('featuredGroups.0.home_url', route('groups.dashboard', $joined, false))->where('featuredGroups.0.resources_url', null)
        ->where('featuredGroups.1.name', $owned->name)->where('featuredGroups.1.home_url', null)
        ->where('featuredGroups.1.calendar_url', null)->where('featuredGroups.1.resources_url', null));
    $owned->memberships()->create(['user_id' => $viewer->id, 'role' => GroupMembership::ROLE_MEMBER, 'joined_at' => now()]);
    $this->get($profile)->assertInertia(fn (Assert $page) => $page->where('featuredGroups.1.role', 'owner')
        ->where('featuredGroups.1.resources_url', route('groups.dashboard.resources.index', $owned, false)));
    $this->actingAs($user);
    $membership->delete();
    $this->get($profile)->assertInertia(fn (Assert $page) => $page->has('featuredGroups', 1)->where('featuredGroups.0.id', $owned->id));
    $this->put($url, ['groups' => []])->assertSessionHasNoErrors();
    expect($user->fresh()->homeProfile->featured_group_ids)->toBe([]);
});

it('pages the same history for visitors and owners while checking each run link for the viewer', function () {
    $user = User::factory()->create();
    $group = Group::factory()->create(['owner_id' => $user->id]);
    $first = Activity::factory()->create(['group_id' => $group->id, 'starts_at' => now()->subDay(), 'status' => Activity::STATUS_COMPLETE, 'is_public' => true]);
    for ($i = 0; $i < 15; $i++) {
        $first->replicate()->fill(['is_public' => false, 'secret_key' => Activity::generateSecretKey()])->save();
    }
    $future = $first->replicate();
    $future->starts_at = now()->addDay();
    $future->save();
    $url = route('profile.runs', ['user' => $user]);
    $guestPage = $this->getJson($url)->assertOk()->assertJsonCount(15, 'data')->assertJsonPath('data.0.url', null);
    $this->getJson($url.'?'.http_build_query($guestPage->json('next_cursor')))
        ->assertJsonPath('data.0.id', $first->id)->assertJsonPath('data.0.url', route('groups.activities.overview', ['group' => $group, 'activity' => $first], false));
    $member = User::factory()->create();
    $group->memberships()->create(['user_id' => $member->id, 'role' => GroupMembership::ROLE_MEMBER, 'joined_at' => now()]);
    $this->actingAs($member)->getJson($url)->assertJsonPath('data.0.url', fn ($url) => is_string($url));
    $page = $this->actingAs($user)->getJson($url)->assertOk()->assertJsonCount(15, 'data');
    expect(collect($page->json('data'))->pluck('id')->all())->not->toContain($first->id, $future->id);
    $this->getJson($url.'?'.http_build_query($page->json('next_cursor')))->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id)->assertJsonPath('next_cursor', null);
});

it('withholds disabled profile sections and protects the activity feed independently of page rendering', function () {
    config(['app.profile_achievements_enabled' => true]);
    $owner = User::factory()->create(['show_profile_activity' => false, 'show_profile_groups' => false]);
    $url = route('profile.show', $owner);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->has('achievements')->missing('featuredGroups')
        ->where('showRecentActivity', false)->missing('runHistory')->missing('weeklyParticipation'));
    $this->getJson(route('profile.runs', $owner))->assertNotFound();
    $owner->update(['show_profile_achievements' => false, 'show_profile_groups' => true]);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->missing('achievements')->has('featuredGroups'));
    $this->actingAs($owner)->get($url)->assertInertia(fn (Assert $page) => $page->has('achievements')
        ->loadDeferredProps('default', fn (Assert $page) => $page->has('weeklyParticipation', 14)->has('runHistory')));
});
