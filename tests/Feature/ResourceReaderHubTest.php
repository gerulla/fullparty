<?php

use App\Models\ActivityType;
use App\Models\Group;
use App\Models\GroupResource;
use App\Models\GroupResourceLibrary;
use App\Models\User;
use App\Services\Groups\GroupRecentActivityService;
use App\Services\RichText\RichTextDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function hub_resource(Group $group, string $title, string $access = 'everyone', ?int $collectionId = null, string $status = 'published', array $activities = []): GroupResource
{
    $resource = GroupResource::factory()->create([
        'group_id' => $group->id, 'collection_id' => $collectionId, 'access_level' => $access,
        'management_access_level' => $access, 'status' => $status, 'published_at' => now(),
    ]);
    $revision = $resource->revisions()->create([
        'editor_user_id' => $group->owner_id, 'editor' => ['name' => 'Editor'], 'state' => 'published',
        'summary' => 'Published guide', 'snapshot' => [
            'title' => $title, 'description' => 'Published introduction', 'body' => RichTextDocument::empty(), 'body_text' => $title,
            'access_level' => $access, 'tags' => ['guide'], 'activity_type_ids' => $activities, 'author' => ['name' => 'Author'],
        ],
    ]);
    $resource->update(['published_revision_id' => $revision->id]);
    $resource->activityTypes()->sync($activities);

    return $resource;
}

beforeEach(function () {
    $this->group = Group::factory()->create();
    $this->group->features()->update(['resource_hub_enabled' => true]);
});

it('uses publication time only for resources this viewer can read', function () {
    $this->travelTo(now()->startOfSecond());
    $baseline = now()->subMonths(2);
    $group = $this->group;
    $group->forceFill(['created_at' => $baseline, 'updated_at' => $baseline])->save();
    $group->memberships()->update(['joined_at' => $baseline]);
    $member = User::factory()->create();
    $group->memberships()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => $baseline]);
    $moderator = User::factory()->create();
    $group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator', 'joined_at' => $baseline]);
    $public = hub_resource($group, 'Guide');
    $public->update(['published_at' => now()->subDays(3), 'working_copy' => ['title' => 'Unpublished edit']]);
    hub_resource($group, 'Staff guide', 'moderator')->update(['published_at' => now()->subDays(2)]);
    hub_resource($group, 'Admin guide', 'admin')->update(['published_at' => now()->subDay()]);
    hub_resource($group, 'Draft', status: 'draft');
    hub_resource($group, 'Archived', status: 'archived');
    hub_resource($group, 'Hidden')->update(['moderation_hidden_at' => now()]);
    $activity = app(GroupRecentActivityService::class);
    expect($activity->forGroup($group, null))->toEqual(now()->subDays(3))
        ->and($activity->forGroup($group, $moderator->id))->toEqual(now()->subDays(2))
        ->and($activity->forGroup($group, $group->owner_id))->toEqual(now()->subDay());

    GroupResourceLibrary::updateOrCreate(['group_id' => $group->id], ['visibility' => 'private']);
    expect($activity->forGroup($group, null))->toEqual($baseline)
        ->and($activity->forGroup($group, $member->id))->toEqual(now()->subDays(3));
    $group->bans()->create(['user_id' => $moderator->id, 'banned_by_user_id' => $group->owner_id]);
    expect($activity->forGroup($group, $moderator->id))->toEqual($baseline);
    $group->features()->update(['resource_hub_enabled' => false]);
    expect($activity->forGroup($group, $group->owner_id))->toEqual($baseline);
});

it('scopes sidebar resources and activity filters to published resources the reader can access', function () {
    $types = ActivityType::factory()->count(4)->withPublishedVersion()->create();
    hub_resource($this->group, 'Everyone guide', activities: [$types[0]->id]);
    hub_resource($this->group, 'Moderator guide', 'moderator', activities: [$types[1]->id]);
    hub_resource($this->group, 'Admin guide', 'admin', activities: [$types[2]->id]);
    hub_resource($this->group, 'Draft guide', status: 'draft', activities: [$types[3]->id]);
    hub_resource($this->group, 'Archived guide', status: 'archived', activities: [$types[3]->id]);
    hub_resource(Group::factory()->create(), 'Foreign guide', activities: [$types[3]->id]);
    GroupResource::where('is_home', false)->update(['is_pinned' => true]);
    $response = $this->getJson(route('public-resources.index', $this->group))->assertOk();
    $reader = $response->json('reader');
    $response->assertJsonMissingPath('auth')->assertJsonMissingPath('reader.recent_resources.0.body');
    $visible = ['Everyone guide'];
    expect(collect($reader['recent_resources'])->pluck('title')->all())->toEqualCanonicalizing($visible)
        ->and(collect($reader['pinned_resources'])->pluck('title')->all())->toEqualCanonicalizing($visible)
        ->and(collect($reader['activities'])->pluck('id')->all())->toEqualCanonicalizing($types->take(count($visible))->modelKeys());
});

it('offers the edit link only when the reader can manage the working copy', function () {
    $resource = hub_resource($this->group, 'Published guide');
    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator', 'joined_at' => now()]);
    $view = route('groups.dashboard.resources.show', ['group' => $this->group, 'slug' => $resource->uuid]);
    $edit = route('groups.dashboard.resources.edit', ['group' => $this->group, 'resource' => $resource], false);

    $this->actingAs($moderator)->get($view)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('resource.edit_url', $edit));
    $resource->update(['management_access_level' => 'admin']);
    $this->get($view)->assertOk()->assertInertia(fn (Assert $page) => $page->where('resource.edit_url', null));
    $this->get($edit)->assertForbidden();

    $this->actingAs($this->group->owner)->get($view)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('resource.edit_url', $edit));
    $this->get($edit)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard/Groups/Resources/Manage')->where('resource.id', $resource->id));
});

it('shows only published enabled Discord command names and titles on public resources', function () {
    $resource = hub_resource($this->group, 'Command guide');
    $snapshot = $resource->publishedRevision->snapshot;
    $snapshot['commands'] = [
        ['name' => 'raid-plan', 'enabled' => true, 'embed' => ['title' => 'Raid plan', 'description' => 'Embed body', 'fields' => [['name' => 'Details', 'value' => 'Embed field']]]],
        ['name' => 'disabled-command', 'enabled' => false, 'embed' => ['title' => 'Disabled title']],
    ];
    $resource->publishedRevision->update(['snapshot' => $snapshot]);
    $resource->update(['working_copy' => array_replace($snapshot, ['commands' => [
        ['name' => 'unpublished-command', 'enabled' => true, 'embed' => ['title' => 'Draft title']],
    ]])]);
    $expected = [['name' => 'raid-plan', 'title' => 'Raid plan']];
    $this->getJson(route('public-resources.show', ['group' => $this->group, 'slug' => $resource->uuid]))
        ->assertOk()->assertJsonPath('data.commands', $expected)->assertJsonMissingPath('data.commands.0.embed');
});

it('previews at most three published edits and appends all older accessible history', function (string $audience, array $levels) {
    $resource = hub_resource($this->group, 'Guide');
    foreach (['everyone', 'moderator', 'admin'] as $level) {
        for ($index = 1; $index <= 3; $index++) {
            $resource->revisions()->create([
                'editor' => ['name' => 'Contributor '.$index, 'avatar_url' => '/avatar.png', 'private_field' => 'Hidden'],
                'state' => 'published', 'summary' => $level.' edit '.$index,
                'snapshot' => ['access_level' => $level, 'body' => ['secret' => 'Never returned']],
            ]);
        }
    }
    $resource->revisions()->create(['editor' => ['name' => 'Draft editor'], 'state' => 'draft', 'summary' => 'Unpublished secret', 'snapshot' => ['access_level' => 'everyone']]);
    $expected = $resource->revisions()->where('state', 'published')->whereIn('snapshot->access_level', $levels)->latest('id')->pluck('id')->all();
    $params = ['group' => $this->group, 'slug' => $resource->uuid];
    if ($audience === 'public') {
        $preview = $this->getJson(route('public-resources.show', $params))->assertOk()->json('data.history');
        $historyUrl = route('public-resources.history', $params);
    } else {
        $user = User::factory()->create();
        $this->group->memberships()->create(['user_id' => $user->id, 'role' => $audience, 'joined_at' => now()]);
        $this->actingAs($user);
        $preview = $this->get(rtrim(config('app.url'), '/').route('groups.dashboard.resources.show', $params, false))->assertOk()->inertiaProps('resource.history');
        $historyUrl = rtrim(config('app.url'), '/').route('groups.dashboard.resources.history', $params, false);
    }
    expect($preview['has_more'])->toBeTrue()->and(array_column($preview['data'], 'id'))->toBe(array_slice($expected, 0, 3));
    $more = $this->getJson($historyUrl.'?before='.$preview['data'][2]['id'])->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')->assertJsonMissingPath('data.0.snapshot')
        ->assertJsonMissingPath('data.0.editor.private_field')->assertJsonMissing(['summary' => 'Unpublished secret']);
    expect(array_column($more->json('data'), 'id'))->toBe(array_slice($expected, 3));
    $this->getJson($historyUrl)->assertOk()->assertJsonCount(count($expected), 'data');
    $this->getJson($historyUrl.'?before=0')->assertUnprocessable();
})->with([
    ['public', ['everyone']],
    ['moderator', ['everyone', 'moderator']],
]);

it('protects reader history against inaccessible and mismatched resources', function () {
    foreach (['draft', 'archived'] as $status) {
        $resource = hub_resource($this->group, $status, status: $status);
        $this->getJson(route('public-resources.history', ['group' => $this->group, 'slug' => $resource->uuid]))->assertNotFound();
    }
    $restricted = hub_resource($this->group, 'Restricted', 'admin');
    $this->getJson(route('public-resources.history', ['group' => $this->group, 'slug' => $restricted->uuid]))->assertNotFound();
    $resource = hub_resource($this->group, 'Visible');
    $foreign = Group::factory()->create();
    $foreign->features()->update(['resource_hub_enabled' => true]);
    $this->getJson(route('public-resources.history', ['group' => $foreign, 'slug' => $resource->uuid]))->assertNotFound();
    $internal = rtrim(config('app.url'), '/').route('groups.dashboard.resources.history', ['group' => $this->group, 'slug' => $resource->uuid], false);
    $this->getJson($internal)->assertUnauthorized();
    $this->group->update(['is_visible' => true]);
    $this->actingAs($foreign->owner)->getJson($internal)->assertRedirect(route('groups.index'));
    $this->group->features()->update(['resource_hub_enabled' => false]);
    $this->getJson(route('public-resources.history', ['group' => $this->group, 'slug' => $resource->uuid]))->assertNotFound();
});

it('finds partial published tags while keeping draft tags private', function () {
    $resource = hub_resource($this->group, 'Moonlit preparation');
    $snapshot = array_replace($resource->publishedRevision->snapshot, ['description' => 'Bring consumables', 'body_text' => 'Meet at the north gate', 'tags' => ['progression', '攻略']]);
    $resource->publishedRevision->update(['snapshot' => $snapshot]);
    $resource->update(['working_copy' => array_replace($snapshot, ['tags' => ['secret-draft-tag']])]);
    hub_resource($this->group, 'Hidden', 'admin')->publishedRevision->update(['snapshot' => $snapshot]);
    hub_resource($this->group, 'Unpublished', status: 'draft')->publishedRevision->update(['snapshot' => $snapshot]);
    $base = route('public-resources.index', $this->group);
    $this->getJson($base.'?'.http_build_query(['q' => 'progres']))->assertOk()
        ->assertJsonPath('resources.total', 1)->assertJsonPath('resources.data.0.id', $resource->id);
    $this->getJson($base.'?q=secret-draft-tag')->assertOk()->assertJsonPath('resources.total', 0);
});
