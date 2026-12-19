<?php

use App\Models\ActivityType;
use App\Models\Character;
use App\Models\DiscordGuildIntegration;
use App\Models\Group;
use App\Models\GroupResource;
use App\Models\GroupResourceCollection;
use App\Models\GroupResourceImage;
use App\Models\GroupResourceLibrary;
use App\Models\IntegrationClient;
use App\Models\User;
use App\Services\Groups\Resources\ResourceImageService;
use App\Services\Groups\Resources\ResourceReaderService;
use App\Services\Groups\Resources\ResourceWorkflowService;
use App\Services\RichText\MarkdownGuideConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function resource_content(array $overrides = []): array
{
    $content = array_replace([
        'title' => 'DRS Bridges', 'slug' => 'drs-bridges', 'description' => 'Bridge strategy', 'body' => '# Bridge guide',
        'access_level' => 'everyone', 'tags' => ['DRS', ' Strategy ', 'drs'], 'activity_type_ids' => [],
        'command' => ['name' => 'Bridges', 'enabled' => true, 'embed' => ['title' => 'Bridge positions', 'description' => 'Manually written embed']],
    ], $overrides);
    if (is_string($content['body'])) {
        $content['body'] = app(MarkdownGuideConverter::class)->convert($content['body']);
    }
    $content['commands'] ??= isset($content['command']) ? [$content['command']] : [];
    unset($content['command']);

    return $content;
}

function resource_create($test, array $overrides = []): GroupResource
{
    return app(ResourceWorkflowService::class)->create($test->group, $test->owner, ['collection_id' => $test->collection->id, 'content' => resource_content($overrides)]);
}

function resource_action($test, GroupResource $resource, string $operation, array $data = [])
{
    $resource->refresh();
    if (in_array($operation, ['save', 'restore'], true)) {
        $data += ['summary' => 'Updated the guide.'];
    }

    return $test->postJson(rtrim(config('app.url'), '/').route('groups.dashboard.resources.update', ['group' => $test->group, 'resource' => $resource, 'operation' => $operation], false), ['version' => $resource->version] + $data);
}

function resource_publish($test, GroupResource $resource): void
{
    $workflow = app(ResourceWorkflowService::class);
    $mutate = fn (string $operation, array $data = []) => $workflow->mutate(
        $test->group, $resource, $test->owner, $operation, ['version' => $resource->refresh()->version] + $data,
    );
    $lease = ['editing_token' => $mutate('acquire')['editing_token']];
    $mutate('save', $lease + ['content' => $resource->working_copy, 'summary' => 'Initial guide.']);
    $mutate('release', $lease);
    $mutate('publish');
    $resource->refresh();
}

beforeEach(function () {
    $this->group = Group::factory()->create();
    $this->group->features()->update(['resource_hub_enabled' => true]);
    GroupResourceLibrary::create(['group_id' => $this->group->id, 'visibility' => 'private']);
    $this->owner = $this->group->owner;
    $this->collection = GroupResourceCollection::create(['group_id' => $this->group->id, 'name' => 'DRS', 'slug' => 'drs']);
    $this->actingAs($this->owner);
    Storage::fake('local');
});

it('converts pending revisions to editable drafts without changing live content or retained history', function () {
    $resource = resource_create($this);
    resource_publish($this, $resource);
    $live = $resource->publishedRevision;
    $snapshot = array_replace($live->snapshot, ['title' => 'Previously pending', 'description' => 'Keep this draft']);
    $pending = $resource->revisions()->create(['snapshot' => $snapshot, 'state' => 'pending', 'editor' => ['name' => 'Original editor'], 'summary' => 'Prepared new instructions.']);
    $resource->update(['pending_revision_id' => $pending->id, 'working_copy' => null]);
    $version = $resource->version;
    $untouched = resource_create($this, ['slug' => 'untouched', 'command' => null]);
    $untouchedCopy = $untouched->working_copy;
    $migration = require database_path('migrations/2026_09_11_000004_convert_pending_resource_revisions_to_drafts.php');
    $migration->up();
    $migration->up();
    expect($resource->fresh()->working_copy)->toBe($snapshot)
        ->and($resource->fresh()->pending_revision_id)->toBeNull()
        ->and($resource->fresh()->published_revision_id)->toBe($live->id)
        ->and($resource->fresh()->version)->toBe($version + 1)
        ->and($live->fresh()->snapshot)->toBe($live->snapshot)
        ->and($pending->fresh()->state)->toBe('draft')
        ->and($pending->fresh()->summary)->toBe('Prepared new instructions.')
        ->and($resource->revisions()->count())->toBe(2)
        ->and($untouched->fresh()->working_copy)->toBe($untouchedCopy);
    resource_action($this, $resource, 'acquire')->assertOk()
        ->assertJsonPath('data.resource.working_copy.title', 'Previously pending')
        ->assertJsonPath('data.resource.published.title', 'DRS Bridges')
        ->assertJsonPath('data.resource.has_unpublished_changes', true);
});

it('rejects raw Markdown, unsafe image links and SVG uploads', function () {
    $payload = resource_content();
    $payload['body'] = '# Legacy text';
    $this->postJson(route('groups.dashboard.resources.store', $this->group), ['collection_id' => $this->collection->id, 'content' => $payload])->assertUnprocessable();
    $payload['body'] = ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['src' => 'javascript:alert(1)']]]];
    $this->postJson(route('groups.dashboard.resources.store', $this->group), ['collection_id' => $this->collection->id, 'content' => $payload])->assertUnprocessable();
    $this->postJson(route('groups.dashboard.resources.images.store', $this->group), [
        'image' => UploadedFile::fake()->create('bad.svg', 10, 'image/svg+xml'), 'alt_text' => '',
    ])->assertUnprocessable();
    expect(GroupResourceImage::count())->toBe(0);
    expect(GroupResource::where('is_home', false)->count())->toBe(0);
});

it('publishes the saved collection activities and disabled embed while retaining the lease', function () {
    $resource = resource_create($this);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $collection = GroupResourceCollection::create(['group_id' => $this->group->id, 'name' => 'Strats', 'slug' => 'strats']);
    $activities = ActivityType::factory()->count(2)->create()->pluck('id')->all();
    $content = resource_content(['title' => 'Saved title', 'activity_type_ids' => $activities]);
    $content['commands'][0]['enabled'] = false;
    resource_action($this, $resource, 'save', [
        'editing_token' => $lease, 'summary' => 'Prepared guide.', 'collection_id' => $collection->id, 'content' => $content,
    ])->assertOk()->assertJsonPath('data.resource.working_copy.title', 'Saved title')->assertJsonPath('data.resource.published', null);
    resource_action($this, $resource, 'publish', ['editing_token' => $lease])->assertOk()
        ->assertJsonPath('data.resource.published.title', 'Saved title')
        ->assertJsonPath('data.resource.published.activity_type_ids', $activities)
        ->assertJsonPath('data.resource.published.commands.0.enabled', false)
        ->assertJsonPath('data.resource.has_unpublished_changes', false)
        ->assertJsonPath('data.resource.collection_id', $collection->id);
    expect($resource->fresh()->activityTypes()->count())->toBe(2)
        ->and($resource->fresh()->tags()->pluck('name')->sort()->values()->all())->toBe(['drs', 'strategy']);
    resource_action($this, $resource, 'heartbeat', ['editing_token' => $lease])->assertOk();
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => array_replace($content, ['title' => 'Next draft'])])->assertOk()
        ->assertJsonPath('data.resource.working_copy.title', 'Next draft')->assertJsonPath('data.resource.published.title', 'Saved title')
        ->assertJsonPath('data.resource.has_unpublished_changes', true);
    $this->assertDatabaseHas('audit_logs', ['action' => 'group.resources.publish']);
});

it('deletes only the selected resource and releases its images command and quota', function () {
    $resource = resource_create($this);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $image = $this->postJson(route('groups.dashboard.resources.images.store', $this->group), [
        'image' => UploadedFile::fake()->image('diagram.png'), 'resource_id' => $resource->id,
        'version' => $resource->fresh()->version, 'editing_token' => $lease, 'alt_text' => 'Bridge diagram',
    ])->assertCreated()->json('data');
    $imagePath = GroupResourceImage::where('uuid', $image['uuid'])->value('path');
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(), 'summary' => 'Prepared guide.'])->assertOk();
    resource_action($this, $resource, 'release', ['editing_token' => $lease])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    $other = resource_create($this, ['slug' => 'other-resource', 'command' => null]);
    $library = GroupResourceLibrary::where('group_id', $this->group->id)->firstOrFail();
    $library->update(['customization' => ['title' => 'Keep this', 'start_resource_id' => $resource->id]]);
    $this->deleteJson(route('groups.dashboard.resources.destroy', ['group' => $this->group, 'resource' => $resource]), [
        'version' => $resource->fresh()->version,
    ])->assertNoContent();
    foreach (['group_resource_revisions', 'group_resource_commands', 'group_resource_slugs', 'group_resource_images'] as $table) {
        $this->assertDatabaseMissing($table, ['resource_id' => $resource->id]);
    }
    $this->assertDatabaseHas('group_resources', ['id' => $other->id]);
    $this->assertDatabaseHas('group_resource_collections', ['id' => $this->collection->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'group.resources.deleted']);
    expect($library->fresh()->storage_used_bytes)->toBe(0)
        ->and($library->fresh()->customization)->toBe(['title' => 'Keep this']);
    Storage::disk('local')->assertMissing($imagePath);
});

it('protects deletion with versions leases and resource permissions', function () {
    $resource = resource_create($this, ['access_level' => 'admin']);
    $url = route('groups.dashboard.resources.destroy', ['group' => $this->group, 'resource' => $resource]);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $version = $resource->fresh()->version;
    $this->deleteJson($url, ['version' => $version - 1])->assertConflict();
    $this->deleteJson($url, ['version' => $version])->assertConflict();
    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator']);
    $this->actingAs($moderator)->deleteJson($url, ['version' => $version])->assertForbidden();
    $this->actingAs($this->owner)->deleteJson($url, ['version' => $version, 'editing_token' => $lease])->assertNoContent();
    $other = GroupResource::factory()->create();
    $this->deleteJson(route('groups.dashboard.resources.destroy', ['group' => $this->group, 'resource' => $other]), ['version' => $other->version])->assertNotFound();
});

it('allows moderators to create drafts but rejects members and foreign collections', function () {
    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator']);
    $this->actingAs($moderator);
    $this->postJson(route('groups.dashboard.resources.store', $this->group), ['collection_id' => $this->collection->id, 'content' => resource_content(['command' => null])])->assertCreated();
    $this->assertDatabaseHas('audit_logs', ['action' => 'group.resources.created']);
    $character = Character::factory()->create(['verified_at' => now()]);
    $this->postJson(route('groups.dashboard.resources.store', $this->group), ['collection_id' => $this->collection->id,
        'content' => resource_content(['slug' => 'forged', 'character_id' => $character->id])])->assertUnprocessable();
    $otherCollection = GroupResourceCollection::create(['group_id' => Group::factory()->create()->id, 'name' => 'Other', 'slug' => 'other']);
    $this->postJson(route('groups.dashboard.resources.store', $this->group), ['collection_id' => $otherCollection->id, 'content' => resource_content(['slug' => 'other'])])->assertNotFound();
    $member = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $member->id, 'role' => 'member']);
    $this->actingAs($member)->postJson(route('groups.dashboard.resources.store', $this->group), ['collection_id' => $this->collection->id, 'content' => resource_content(['slug' => 'member'])])->assertForbidden();
    expect(GroupResource::where('is_home', false)->count())->toBe(1);
});

it('keeps restricted resource details out of the workspace and on-demand JSON', function () {
    $secret = resource_create($this, ['slug' => 'admin-guide', 'access_level' => 'admin', 'command' => null]);
    $visible = resource_create($this, ['slug' => 'everyone-guide']);
    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator']);
    $verified = Character::factory()->create(['user_id' => $moderator->id, 'verified_at' => now()]);
    Character::factory()->create(['user_id' => $moderator->id, 'verified_at' => null]);
    $this->actingAs($moderator);
    $this->get(route('groups.dashboard.resources.manage', $this->group))->assertInertia(fn (Assert $page) => $page
        ->has('workspace.resources', 2)->where('workspace.resources.0.is_home', true)->where('workspace.resources.1.id', $visible->id)
        ->missing('workspace.resources.1.commands.0.embed')->missing('workspace.resources.1.summary.body')
        ->has('workspace.authors', 2)->where('workspace.authors.1.name', $verified->name));
    $this->getJson(route('groups.dashboard.resources.edit', ['group' => $this->group, 'resource' => $secret]))->assertForbidden();
    resource_action($this, $secret, 'acquire')->assertForbidden();
    $other = GroupResource::factory()->create();
    $this->getJson(route('groups.dashboard.resources.edit', ['group' => $this->group, 'resource' => $other]))->assertNotFound();
    resource_action($this, $other, 'acquire')->assertNotFound();
});

it('enforces exclusive expiring leases and optimistic versions even for the same editor', function () {
    $resource = resource_create($this);
    $lease = resource_action($this, $resource, 'acquire')->assertOk()->json('data.editing_token');
    resource_action($this, $resource, 'acquire')->assertConflict();
    resource_action($this, $resource, 'save', ['editing_token' => str_repeat('a', 64), 'content' => resource_content()])->assertConflict();
    resource_action($this, $resource, 'acquire', ['editing_token' => $lease])->assertOk()->assertJsonPath('data.editing_token', $lease);
    $staleVersion = $resource->fresh()->version;
    resource_action($this, $resource, 'heartbeat', ['editing_token' => $lease])->assertOk();
    $this->postJson(route('groups.dashboard.resources.update', ['group' => $this->group, 'resource' => $resource, 'operation' => 'release']), ['version' => $staleVersion, 'editing_token' => $lease])->assertConflict();
    $this->travel(16)->minutes();
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content()])->assertConflict();
    resource_action($this, $resource, 'acquire')->assertOk();
});

it('recursively prunes restricted branches and never exposes admin data on the public host', function () {
    $this->get('https://'.config('group_resources.public_host').'/en/groups/'.$this->group->slug.'/dashboard/content/resources')->assertNotFound();
    $child = GroupResourceCollection::create(['group_id' => $this->group->id, 'parent_id' => $this->collection->id, 'name' => 'Secret guides', 'slug' => 'secret']);
    $this->collection = $child;
    $resource = resource_create($this, ['access_level' => 'admin']);
    resource_publish($this, $resource);
    GroupResourceLibrary::where('group_id', $this->group->id)->update(['visibility' => 'public']);
    $this->getJson(route('public-resources.index', $this->group))->assertOk()->assertJsonCount(0, 'collections')->assertJsonPath('resources.total', 1)->assertJsonPath('resource.is_home', true)->assertJsonMissingPath('auth');
    $this->getJson(route('public-resources.show', ['group' => $this->group, 'slug' => $resource->slug]))->assertNotFound();
    $this->getJson(route('public-resources.collections.show', ['group' => $this->group, 'collectionSlug' => 'secret']))->assertNotFound();
    $public = resource_create($this, ['slug' => 'open-guide', 'command' => null]);
    resource_publish($this, $public);
    $this->getJson(route('public-resources.index', $this->group))->assertOk()->assertJsonCount(2, 'collections')->assertJsonPath('resources.total', 2);
    GroupResourceLibrary::where('group_id', $this->group->id)->update(['visibility' => 'private']);
    $this->getJson(route('public-resources.index', $this->group))->assertNotFound();
});

it('prevents collection cycles and deletes only empty or safely relocated contents', function () {
    $child = $this->postJson(route('groups.dashboard.resources.collections.store', $this->group), ['name' => 'Child', 'slug' => 'child', 'parent_id' => $this->collection->id])->assertCreated()->json('data.id');
    $this->putJson(route('groups.dashboard.resources.collections.update', ['group' => $this->group, 'collection' => $this->collection]), ['name' => 'DRS', 'slug' => 'drs', 'parent_id' => $child])->assertUnprocessable();
    $url = route('groups.dashboard.resources.collections.destroy', ['group' => $this->group, 'collection' => $this->collection]);
    $this->deleteJson($url)->assertUnprocessable();
    $this->deleteJson($url, ['destination_id' => $child])->assertUnprocessable();
    $dest = GroupResourceCollection::create(['group_id' => $this->group->id, 'name' => 'Other', 'slug' => 'other']);
    $resource = resource_create($this);
    $this->deleteJson($url, ['destination_id' => $dest->id])->assertNoContent();
    expect($resource->fresh()->collection_id)->toBe($dest->id)->and(GroupResourceCollection::find($child)->parent_id)->toBe($dest->id);
});

it('uploads protected images, enforces quota, and retains images in old revisions', function () {
    $resource = resource_create($this);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $upload = route('groups.dashboard.resources.images.store', $this->group);
    $image = $this->postJson($upload, ['image' => UploadedFile::fake()->image('diagram.png', 400, 400), 'resource_id' => $resource->id, 'version' => $resource->fresh()->version, 'editing_token' => $lease, 'alt_text' => 'Positions'])->assertCreated()->json('data');
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['body' => '![Positions]('.$image['url'].')'])])->assertOk();
    resource_action($this, $resource, 'release', ['editing_token' => $lease, 'summary' => 'Add a diagram.'])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    $this->get($image['url'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->getJson(route('public-resources.images.show', ['image' => $image['uuid']]))->assertNotFound();
    GroupResourceLibrary::where('group_id', $this->group->id)->update(['visibility' => 'public']);
    $this->get(route('public-resources.images.show', ['image' => $image['uuid']]))->assertOk();
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    config(['group_resources.quota_bytes' => 1]);
    $this->postJson($upload, ['image' => UploadedFile::fake()->image('extra.png'), 'resource_id' => $resource->id, 'version' => $resource->fresh()->version, 'editing_token' => $lease, 'alt_text' => ''])->assertUnprocessable();
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content()])->assertOk();
    resource_action($this, $resource, 'release', ['editing_token' => $lease, 'summary' => 'Remove live diagram.'])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    $this->deleteJson(rtrim(config('app.url'), '/').route('groups.dashboard.resources.images.destroy', ['group' => $this->group, 'image' => $image['uuid']], false))
        ->assertUnprocessable()->assertJsonValidationErrors('image');
    $this->travel(2)->days();
    expect(app(ResourceImageService::class)->cleanup())->toBe(0);
    $this->assertDatabaseHas('group_resource_images', ['uuid' => $image['uuid']]);
    $this->getJson(route('public-resources.images.show', ['image' => $image['uuid']]))->assertNotFound();
});

it('loads saved versions without mutation and saves them as new revisions with their original attribution', function () {
    $author = Character::factory()->create(['user_id' => $this->owner->id]);
    $resource = resource_create($this, ['character_id' => $author->id]);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['character_id' => $author->id])])->assertOk();
    $old = $resource->revisions()->firstOrFail();
    resource_action($this, $resource, 'release', ['editing_token' => $lease])->assertOk();
    $old->refresh();
    $originalSnapshot = $old->snapshot;
    $collection = GroupResourceCollection::create(['group_id' => $this->group->id, 'name' => 'Other', 'slug' => 'other']);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    resource_action($this, $resource, 'save', [
        'editing_token' => $lease, 'collection_id' => $collection->id,
        'content' => resource_content(['title' => 'Current guide', 'character_id' => null]),
    ])->assertOk();
    resource_action($this, $resource, 'release', ['editing_token' => $lease])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    $publishedId = $resource->fresh()->published_revision_id;
    $version = $resource->fresh()->version;

    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator']);
    $this->actingAs($moderator);
    $response = $this->getJson(route('groups.dashboard.resources.revisions.show', ['group' => $this->group, 'resource' => $resource, 'revisionId' => $old->id]))
        ->assertOk()->assertJsonPath('data.state', 'draft')
        ->assertJsonPath('data.snapshot.collection_id', $this->collection->id)
        ->assertJsonPath('data.snapshot.author.id', $author->id);
    expect($resource->fresh()->version)->toBe($version)->and($resource->revisions()->count())->toBe(2);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $payload = [
        'editing_token' => $lease, 'source_revision_id' => $old->id,
        'content' => $response->json('data.snapshot'), 'collection_id' => $this->collection->id,
    ];
    resource_action($this, $resource, 'save', $payload + ['summary' => null])->assertUnprocessable()->assertJsonValidationErrors('summary');
    resource_action($this, $resource, 'save', $payload + ['summary' => 'Reused the original guide.'])->assertOk()
        ->assertJsonPath('data.resource.working_copy.author.id', $author->id)
        ->assertJsonPath('data.resource.working_copy.title', 'DRS Bridges');
    expect($resource->fresh()->published_revision_id)->toBe($publishedId)
        ->and($resource->publishedRevision->snapshot['title'])->toBe('Current guide')
        ->and($resource->revisions()->count())->toBe(3)
        ->and($old->fresh()->snapshot)->toBe($originalSnapshot)
        ->and($old->fresh()->state)->toBe('draft');
    $new = $resource->revisions()->latest('id')->firstOrFail();
    expect($new->state)->toBe('draft')->and($new->editor_user_id)->toBe($moderator->id)
        ->and($new->snapshot['collection_id'])->toBe($this->collection->id);
});

it('prevents moderators using foreign or historical admin revisions and changing admin access', function () {
    $resource = resource_create($this, ['access_level' => 'admin', 'body' => 'Admin secret']);
    resource_publish($this, $resource);
    $adminRevision = $resource->published_revision_id;
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content()])->assertOk();
    resource_action($this, $resource, 'release', ['editing_token' => $lease, 'summary' => 'Publish safe copy.'])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator']);
    $this->actingAs($moderator);
    $this->getJson(route('groups.dashboard.resources.revisions.show', ['group' => $this->group, 'resource' => $resource, 'revisionId' => $adminRevision]))->assertNotFound();
    $this->get(route('groups.dashboard.resources.edit', ['group' => $this->group, 'resource' => $resource]))->assertInertia(fn (Assert $page) => $page->has('resource.history', 2));
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $other = resource_create($this, ['slug' => 'other', 'command' => null]);
    resource_publish($this, $other);
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'source_revision_id' => $other->published_revision_id, 'content' => resource_content()])->assertNotFound();
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'source_revision_id' => $adminRevision, 'content' => resource_content()])->assertNotFound();
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['access_level' => 'admin'])])->assertUnprocessable();
});

it('blocks moderator access when an admin-only draft exists', function () {
    $resource = resource_create($this);
    resource_publish($this, $resource);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['access_level' => 'admin', 'body' => 'Pending admin secret'])])->assertOk();
    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator']);
    $this->actingAs($moderator);
    $this->get(route('groups.dashboard.resources.manage', $this->group))->assertInertia(fn (Assert $page) => $page->where('resources.total', 1)->where('resources.data.0.is_home', true));
    $this->get(route('groups.dashboard.resources.edit', ['group' => $this->group, 'resource' => $resource]))->assertForbidden();
    resource_action($this, $resource, 'publish')->assertForbidden();
});

it('ignores site admin status and preserves group bans', function () {
    $resource = resource_create($this);
    $user = User::factory()->create(['is_admin' => true]);
    $this->group->memberships()->create(['user_id' => $user->id, 'role' => 'member']);
    $this->actingAs($user);
    resource_action($this, $resource, 'acquire')->assertForbidden();
    $this->group->bans()->create(['user_id' => $user->id, 'banned_by_user_id' => $this->owner->id, 'reason' => 'Test']);
    $this->get(route('groups.dashboard.resources.index', $this->group))->assertForbidden();
});

it('requires resource scope and an active guild link and preserves disabled configurations', function () {
    $resource = resource_create($this);
    resource_publish($this, $resource);
    $token = IntegrationClient::makePlainApiToken();
    $client = IntegrationClient::factory()->create(['api_token_hash' => IntegrationClient::hashApiToken($token), 'scopes' => [IntegrationClient::SCOPE_RUNS_READ]]);
    $link = DiscordGuildIntegration::create(['group_id' => $this->group->id, 'discord_guild_id' => '123456', 'guild_installed_at' => now()]);
    $url = route('api.integrations.resource-commands.show', ['commandName' => 'bridges']);
    $body = ['discord_guild_id' => '123456'];
    $this->postJson($url, $body)->assertUnauthorized();
    $this->withToken($token)->postJson($url, $body)->assertForbidden();
    $client->update(['scopes' => [IntegrationClient::SCOPE_RESOURCES_READ]]);
    $this->withToken($token)->postJson($url, ['discord_guild_id' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('discord_guild_id');
    $link->update(['removed_at' => now()]);
    $this->withToken($token)->postJson($url, $body)->assertNotFound();
    $link->update(['removed_at' => null]);
    $this->group->features()->update(['resource_hub_enabled' => false]);
    $this->withToken($token)->postJson($url, $body)->assertNotFound();
    $this->group->features()->update(['resource_hub_enabled' => true]);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $content = resource_content();
    $content['commands'][0]['enabled'] = false;
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => $content])->assertOk();
    resource_action($this, $resource, 'release', ['editing_token' => $lease, 'summary' => 'Disable command.'])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    $this->withToken($token)->postJson($url, $body)->assertOk()->assertJsonPath('found', false)->assertJsonCount(0, 'data');
    expect($resource->fresh()->commands->first()->embed['title'])->toBe('Bridge positions')->and($resource->fresh()->commands->first()->enabled)->toBeFalse();
});

it('allows deleting a group with nested resource collections without breaking the existing workflow', function () {
    $this->collection = GroupResourceCollection::create(['group_id' => $this->group->id, 'parent_id' => $this->collection->id, 'name' => 'Child', 'slug' => 'child']);
    $resource = resource_create($this);
    resource_publish($this, $resource);
    $this->group->delete();
    expect(GroupResource::count())->toBe(0)->and(GroupResourceCollection::count())->toBe(0);
});

it('prevents reusing an old admin image through a lower-access resource edit', function () {
    $resource = resource_create($this, ['access_level' => 'admin']);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $image = $this->postJson(route('groups.dashboard.resources.images.store', $this->group), ['image' => UploadedFile::fake()->image('secret.png'), 'resource_id' => $resource->id, 'version' => $resource->fresh()->version, 'editing_token' => $lease, 'alt_text' => ''])->assertCreated()->json('data');
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['access_level' => 'admin', 'body' => '![Secret]('.$image['url'].')'])])->assertOk();
    resource_action($this, $resource, 'release', ['editing_token' => $lease, 'summary' => 'Save admin diagram.'])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content()])->assertOk();
    resource_action($this, $resource, 'release', ['editing_token' => $lease, 'summary' => 'Publish a safe guide.'])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator']);
    $this->actingAs($moderator)->getJson($image['url'])->assertNotFound();
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['body' => '![Secret]('.$image['url'].')'])])->assertUnprocessable();
});

it('resolves command access from the requested guild rather than a supplied group id', function () {
    $resource = resource_create($this);
    resource_publish($this, $resource);
    $otherGroup = Group::factory()->create();
    $otherGroup->features()->update(['resource_hub_enabled' => true]);
    DiscordGuildIntegration::create(['group_id' => $this->group->id, 'discord_guild_id' => '123456', 'guild_installed_at' => now()]);
    DiscordGuildIntegration::create(['group_id' => $otherGroup->id, 'discord_guild_id' => '654321', 'guild_installed_at' => now()]);
    $token = IntegrationClient::makePlainApiToken();
    IntegrationClient::factory()->create(['api_token_hash' => IntegrationClient::hashApiToken($token), 'scopes' => [IntegrationClient::SCOPE_RESOURCES_READ]]);

    $body = ['discord_guild_id' => '654321', 'group_id' => $this->group->id];
    $this->withToken($token)->postJson(route('api.integrations.resource-commands.index'), $body)
        ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.group_id', $otherGroup->id);
    $this->withToken($token)->postJson(route('api.integrations.resource-commands.show', ['commandName' => 'bridges']), $body)->assertOk()->assertJsonPath('found', false)->assertJsonCount(0, 'data')->assertJsonPath('meta.group_id', $otherGroup->id);
    $this->withToken($token)->postJson(route('api.integrations.resource-commands.show', ['commandName' => 'bridges']), ['discord_guild_id' => '123456'])->assertOk();
    $this->withToken($token)->postJson(route('api.integrations.resource-commands.index'), ['discord_guild_id' => '999999'])->assertNotFound();
});

it('removes the redundant client binding without changing existing guild links', function () {
    $link = DiscordGuildIntegration::create(['group_id' => $this->group->id, 'discord_guild_id' => '123456', 'guild_installed_at' => now(), 'name' => 'Existing server']);
    $before = $link->fresh()->getAttributes();
    $migration = require database_path('migrations/2026_09_09_231500_remove_client_binding_from_discord_guild_integrations.php');
    $migration->down();
    $client = IntegrationClient::factory()->create();
    DB::table('discord_guild_integrations')->where('id', $link->id)->update(['integration_client_id' => $client->id]);
    $migration->up();

    expect(Schema::hasColumn('discord_guild_integrations', 'integration_client_id'))->toBeFalse()
        ->and($link->fresh()->getAttributes())->toBe($before);
});

it('publishes multiple independent commands and paginates them without changing bot payloads', function () {
    $commands = [
        ['name' => 'west', 'enabled' => true, 'embed' => ['title' => 'West bridge', 'description' => str_repeat('w', 3500)]],
        ['name' => 'east', 'enabled' => true, 'embed' => ['title' => 'East bridge', 'description' => str_repeat('e', 3500)]],
        ['name' => 'backup', 'enabled' => false, 'embed' => ['title' => 'Backup plan']],
    ];
    $resource = resource_create($this, ['commands' => $commands]);
    resource_publish($this, $resource);
    expect($resource->commands()->count())->toBe(3);
    DiscordGuildIntegration::create(['group_id' => $this->group->id, 'discord_guild_id' => '123456', 'guild_installed_at' => now()]);
    $token = IntegrationClient::makePlainApiToken();
    IntegrationClient::factory()->create(['api_token_hash' => IntegrationClient::hashApiToken($token), 'scopes' => [IntegrationClient::SCOPE_RESOURCES_READ]]);
    $body = ['discord_guild_id' => '123456'];
    $this->withToken($token)->postJson(route('api.integrations.resource-commands.index'), $body + ['per_page' => 1])
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.command_name', 'east')->assertJsonPath('meta.total', 2)->assertJsonPath('meta.next_page', 2);
    $show = fn ($name) => $this->withToken($token)->postJson(route('api.integrations.resource-commands.show', ['commandName' => $name]), $body);
    $show('west')->assertOk()->assertJsonPath('data.embed.title', 'West bridge')->assertJsonPath('data.embed.footer.text', 'FullParty')->assertJsonMissingPath('data.embeds');
    $show('east')->assertOk()->assertJsonPath('data.embed.title', 'East bridge');
    $show('backup')->assertOk()->assertJsonPath('found', false)->assertJsonCount(0, 'data');

    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['commands' => [$commands[0]]])])->assertOk();
    $show('east')->assertOk()->assertJsonPath('data.embed.title', 'East bridge');
    resource_action($this, $resource, 'release', ['editing_token' => $lease])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    $show('east')->assertOk()->assertJsonPath('found', false)->assertJsonCount(0, 'data');
    $show('west')->assertOk();
    expect($resource->commands()->pluck('name')->all())->toBe(['west'])
        ->and($resource->revisions()->oldest('id')->first()->snapshot['commands'])->toHaveCount(3);
});

it('validates every embed and reserves every command name within and across resources', function () {
    $command = fn ($name) => ['name' => $name, 'enabled' => true, 'embed' => ['title' => $name]];
    $store = fn ($commands, $slug = 'drs-bridges') => $this->postJson(route('groups.dashboard.resources.store', $this->group), ['content' => resource_content(['slug' => $slug, 'commands' => $commands])]);
    $store([$command('west'), $command('WEST')])->assertUnprocessable()->assertJsonValidationErrors('commands.1.name');
    $store([$command('west'), $command('list')])->assertUnprocessable()->assertJsonValidationErrors('commands.1.name');
    $bad = $command('east');
    $bad['embed']['footer'] = ['text' => 'Spoofed'];
    $store([$command('west'), $bad])->assertUnprocessable()->assertJsonValidationErrors('commands.1.embed');
    $store([$command('west'), $command('east')])->assertCreated();
    $store([$command('new'), $command('EAST')], 'other')->assertUnprocessable()->assertJsonValidationErrors('content.commands.1.name');
});

it('accepts fifteen embeds but rejects a sixteenth on creation and saving without changing published commands', function () {
    $commands = array_map(fn ($index) => ['name' => 'plan-'.$index, 'enabled' => true, 'embed' => ['title' => 'Plan '.$index]], range(1, 16));
    $this->postJson(route('groups.dashboard.resources.store', $this->group), ['content' => resource_content(['commands' => $commands])])
        ->assertUnprocessable()->assertJsonValidationErrors('commands');
    $resource = resource_create($this, ['commands' => array_slice($commands, 0, 15)]);
    resource_publish($this, $resource);
    expect($resource->commands()->count())->toBe(15);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $version = $resource->fresh()->version;
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['commands' => $commands])])
        ->assertUnprocessable()->assertJsonValidationErrors('commands');
    expect($resource->fresh()->version)->toBe($version)
        ->and($resource->fresh()->working_copy['commands'])->toHaveCount(15)
        ->and($resource->commands()->count())->toBe(15);
});

it('forces embed attribution and edit timestamps regardless of supplied metadata', function () {
    $this->freezeTime();
    $this->group->update(['profile_picture_url' => '/storage/group.png']);
    GroupResourceLibrary::where('group_id', $this->group->id)->update(['visibility' => 'public']);
    $commands = [['name' => 'plan', 'enabled' => true, 'updated_at' => '2000-01-01T00:00:00Z', 'embed' => [
        'title' => 'Plan', 'timestamp' => 'not-a-date', 'author' => ['name' => 'Forged', 'url' => 'javascript:alert(1)', 'icon_url' => 'https://example.com/forged.png'],
    ]]];
    $resource = resource_create($this, ['commands' => $commands]);
    $saved = $resource->working_copy['commands'][0];
    $url = route('public-resources.show', ['group' => $this->group, 'slug' => $resource->uuid]);
    expect($saved['updated_at'])->toBe(now()->toIso8601String())
        ->and($saved['embed']['timestamp'])->toBe($saved['updated_at'])
        ->and($saved['embed']['author'])->toBe(['name' => 'DRS Bridges', 'url' => $url, 'icon_url' => rtrim(config('app.url'), '/').'/storage/group.png']);
    $context = app(ResourceReaderService::class)->workspace($this->group, $this->owner)['embed_context'];
    expect($context['group_icon_url'])->toBe($saved['embed']['author']['icon_url'])
        ->and($context['public_base_url'])->toBe(route('public-resources.index', ['group' => $this->group]));
});

it('bot attribution follows published content and current group settings without leaking pending resource titles', function () {
    $this->freezeTime();
    $this->group->update(['profile_picture_url' => 'https://example.com/group.png']);
    GroupResourceLibrary::where('group_id', $this->group->id)->update(['visibility' => 'public']);
    $resource = resource_create($this);
    $savedAt = $resource->working_copy['commands'][0]['updated_at'];
    resource_publish($this, $resource);
    DiscordGuildIntegration::create(['group_id' => $this->group->id, 'discord_guild_id' => '123456', 'guild_installed_at' => now()]);
    $token = IntegrationClient::makePlainApiToken();
    IntegrationClient::factory()->create(['api_token_hash' => IntegrationClient::hashApiToken($token), 'scopes' => [IntegrationClient::SCOPE_RESOURCES_READ]]);
    $fetch = fn () => $this->withToken($token)->postJson(route('api.integrations.resource-commands.show', ['commandName' => 'bridges']), ['discord_guild_id' => '123456']);
    $publicUrl = route('public-resources.show', ['group' => $this->group, 'slug' => $resource->uuid]);
    $fetch()->assertOk()->assertJsonPath('data.embed.author.name', 'DRS Bridges')->assertJsonPath('data.embed.author.url', $publicUrl)
        ->assertJsonPath('data.embed.author.icon_url', 'https://example.com/group.png')->assertJsonPath('data.embed.timestamp', $savedAt);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $this->travel(1)->minutes();
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['title' => 'Pending title', 'access_level' => 'moderator'])])->assertOk();
    $fetch()->assertOk()->assertJsonPath('data.embed.author.name', 'DRS Bridges');
    $this->group->update(['profile_picture_url' => null]);
    GroupResourceLibrary::where('group_id', $this->group->id)->update(['visibility' => 'private']);
    $fetch()->assertOk()->assertJsonMissingPath('data.embed.author.url')->assertJsonMissingPath('data.embed.author.icon_url')->assertJsonCount(0, 'data.components');
    GroupResourceLibrary::where('group_id', $this->group->id)->update(['visibility' => 'public']);
    resource_action($this, $resource, 'publish', ['editing_token' => $lease])->assertOk();
    $fetch()->assertOk()->assertJsonPath('data.embed.author.name', 'Pending title')->assertJsonMissingPath('data.embed.author.url')->assertJsonPath('data.embed.timestamp', $savedAt);
});

it('tracks assets from every embed and keeps the lightweight tree payload free of full embeds', function () {
    $resource = resource_create($this, ['commands' => []]);
    $lease = resource_action($this, $resource, 'acquire')->json('data.editing_token');
    $images = [];
    foreach (['west', 'east'] as $name) {
        $images[] = $this->postJson(route('groups.dashboard.resources.images.store', $this->group), [
            'image' => UploadedFile::fake()->image($name.'.png'), 'resource_id' => $resource->id,
            'version' => $resource->fresh()->version, 'editing_token' => $lease, 'alt_text' => $name,
        ])->assertCreated()->json('data');
    }
    $commands = array_map(fn ($image, $index) => ['name' => 'side-'.$index, 'enabled' => true, 'embed' => ['title' => 'Side '.$index, 'image' => ['asset_id' => $image['uuid']]]], $images, [0, 1]);
    resource_action($this, $resource, 'save', ['editing_token' => $lease, 'content' => resource_content(['commands' => $commands])])->assertOk();
    expect($resource->fresh()->working_copy['image_ids'])->toBe(array_column($images, 'uuid'));
    $workspace = app(ResourceReaderService::class)->workspace($this->group, $this->owner);
    $summary = collect($workspace['resources'])->firstWhere('id', $resource->id);
    expect($summary['commands'])->toBe([['name' => 'side-0', 'enabled' => true], ['name' => 'side-1', 'enabled' => true]]);
    resource_action($this, $resource, 'release', ['editing_token' => $lease])->assertOk();
    resource_action($this, $resource, 'publish')->assertOk();
    DiscordGuildIntegration::create(['group_id' => $this->group->id, 'discord_guild_id' => '123456', 'guild_installed_at' => now()]);
    $token = IntegrationClient::makePlainApiToken();
    IntegrationClient::factory()->create(['api_token_hash' => IntegrationClient::hashApiToken($token), 'scopes' => [IntegrationClient::SCOPE_RESOURCES_READ]]);
    $payload = $this->withToken($token)->postJson(route('api.integrations.resource-commands.show', ['commandName' => 'side-1']), ['discord_guild_id' => '123456'])->assertOk()->json('data');
    expect($payload['assets'])->toHaveCount(1)->and($payload['assets'][0]['id'])->toBe($images[1]['uuid']);
    $this->withToken($token)->get($payload['assets'][0]['url'])->assertOk();
    $this->getJson(route('public-resources.images.show', ['image' => $images[1]['uuid']]))->assertNotFound();
    $this->withToken($token)->get(route('api.integrations.resource-commands.images.show', ['discordGuildId' => '123456', 'commandName' => 'side-1', 'image' => $images[0]['uuid']]))->assertNotFound();
    resource_action($this, $resource, 'unpublish')->assertOk();
    $this->withToken($token)->get($payload['assets'][0]['url'])->assertNotFound();
});
