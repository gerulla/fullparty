<?php

use App\Models\Group;
use App\Models\GroupResource;
use App\Models\User;
use App\Services\Groups\Resources\ResourceReaderService;
use App\Services\RichText\RichTextDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->group = Group::factory()->create();
    $this->group->features()->update(['resource_hub_enabled' => true]);
    $this->actingAs($this->group->owner);
    $this->content = ['title' => 'Guide', 'slug' => 'guide', 'description' => '', 'body' => RichTextDocument::empty(), 'access_level' => 'everyone', 'tags' => [], 'activity_type_ids' => [], 'commands' => [], 'author' => ['name' => 'Author']];
    $this->makeResource = fn (array $data = []) => GroupResource::factory()->create(array_replace([
        'group_id' => $this->group->id, 'collection_id' => null, 'working_copy' => $this->content,
    ], $data));
    $this->action = fn (GroupResource $resource, string $operation, array $data = []) => $this->postJson(route('groups.dashboard.resources.update', [
        'group' => $this->group, 'resource' => $resource, 'operation' => $operation,
    ]), array_replace(['version' => $resource->refresh()->version], $data));
});

it('pins and unpins without modifying content, edit time or revision history', function () {
    $resource = ($this->makeResource)();
    $updated = $resource->updated_at;
    $version = $resource->refresh()->version;
    $token = ($this->action)($resource, 'acquire')->assertOk()->json('data.editing_token');
    ($this->action)($resource, 'pin', ['is_pinned' => true])->assertConflict();
    ($this->action)($resource, 'pin', ['is_pinned' => true, 'editing_token' => $token, 'version' => $version])->assertConflict();
    $this->travel(1)->minutes();
    ($this->action)($resource, 'pin', ['is_pinned' => true, 'editing_token' => $token])->assertOk()->assertJsonPath('data.resource.is_pinned', true);
    expect($resource->refresh()->working_copy)->toBe($this->content)
        ->and($resource->updated_at->equalTo($updated))->toBeTrue()
        ->and($resource->revisions()->count())->toBe(0);
    $workspace = app(ResourceReaderService::class)->workspace($this->group, $this->group->owner);
    expect($workspace['pin_limit'])->toBe(6)
        ->and(collect($workspace['resources'])->firstWhere('id', $resource->id)['is_pinned'])->toBeTrue();
    ($this->action)($resource, 'pin', ['is_pinned' => false, 'editing_token' => $token])->assertOk()->assertJsonPath('data.resource.is_pinned', false);
    foreach (['pin', 'unpin'] as $action) {
        $this->assertDatabaseHas('audit_logs', ['action' => 'group.resources.'.$action, 'subject_id' => $resource->id]);
    }
});

it('enforces the limit through creation and organization including restricted pins', function () {
    foreach (range(1, 6) as $number) {
        ($this->makeResource)(['is_pinned' => true, 'access_level' => 'admin', 'management_access_level' => 'admin']);
    }
    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator']);
    $this->actingAs($moderator);
    $resource = ($this->makeResource)();
    ($this->action)($resource, 'organize', ['collection_id' => null, 'is_pinned' => true])->assertUnprocessable()->assertJsonValidationErrors('is_pinned');
    ($this->action)($resource, 'pin', ['is_pinned' => true])->assertUnprocessable()->assertJsonValidationErrors('is_pinned');
    $this->postJson(route('groups.dashboard.resources.store', $this->group), ['content' => array_replace($this->content, ['slug' => 'new-guide']), 'is_pinned' => true])
        ->assertUnprocessable()->assertJsonValidationErrors('is_pinned');
    expect($resource->fresh()->is_pinned)->toBeFalse();
});

it('prevents moderators pinning restricted or foreign resources', function () {
    $resource = ($this->makeResource)(['management_access_level' => 'admin']);
    $user = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $user->id, 'role' => 'moderator']);
    $this->actingAs($user);
    ($this->action)(GroupResource::factory()->create(), 'pin', ['is_pinned' => true])->assertNotFound();
    ($this->action)($resource, 'pin', ['is_pinned' => true])->assertForbidden();
    expect($resource->fresh()->is_pinned)->toBeFalse();
});
