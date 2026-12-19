<?php

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\GroupResource;
use App\Models\GroupResourceCollection;
use App\Models\GroupResourceImage;
use App\Models\GroupResourceLibrary;
use App\Models\User;
use App\Services\Groups\Resources\ResourceStarterContent;
use App\Services\Groups\Resources\ResourceWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function starter_settings(Group $group, bool $enabled = true): array
{
    return $group->only(['name', 'description', 'discord_invite_url', 'datacenter', 'join_mode', 'is_visible'])
        + ['features' => ['resource_hub_enabled' => $enabled]];
}

beforeEach(function () {
    Storage::fake('local');
    $this->group = Group::factory()->create();
    $this->actingAs($this->group->owner);
    $this->settingsUrl = route('groups.dashboard.settings.update', $this->group);
});

it('keeps edited resources and their locale when settings are saved or the feature is enabled again', function () {
    $this->withSession(['locale' => 'de'])->put($this->settingsUrl, starter_settings($this->group))->assertSessionHasNoErrors();
    $prep = GroupResource::where('group_id', $this->group->id)->where('slug', 'starter-raid-preparation')->sole();
    $image = GroupResourceImage::where('group_id', $this->group->id)->sole();
    Storage::disk('local')->assertExists($image->path);
    expect($prep->publishedRevision->snapshot['title'])->toBe(__('resource_starter.raid-preparation.title', [], 'de'))
        ->and($prep->publishedRevision->snapshot['image_ids'])->toContain($image->uuid);
    $this->assertDatabaseHas('audit_logs', ['action' => 'group.resources.publish', 'scope_id' => $this->group->id]);
    $resource = GroupResource::where('group_id', $this->group->id)->where('slug', 'starter-practice-draft')->sole();
    $workflow = app(ResourceWorkflowService::class);
    $group = $this->group->fresh();
    $lease = $workflow->mutate($group, $resource, $group->owner, 'acquire', ['version' => $resource->version]);
    $content = array_replace($resource->fresh()->working_copy, ['title' => 'Our own guide']);
    $saved = $workflow->mutate($group, $resource, $group->owner, 'save', [
        'version' => $lease['version'], 'editing_token' => $lease['editing_token'], 'content' => $content, 'summary' => 'Made this guide our own.',
    ]);
    $workflow->mutate($group, $resource, $group->owner, 'release', ['version' => $saved['version'], 'editing_token' => $lease['editing_token']]);
    $ids = GroupResource::where('group_id', $group->id)->pluck('id')->all();
    $marker = $group->features->resource_hub_initialized_at;
    $revisionCount = DB::table('group_resource_revisions')->count();
    $this->put($this->settingsUrl, starter_settings($group))->assertSessionHasNoErrors();
    $this->put($this->settingsUrl, starter_settings($group, false))->assertSessionHasNoErrors();
    $this->withSession(['locale' => 'ja'])->put($this->settingsUrl, starter_settings($group))->assertSessionHasNoErrors();

    expect(GroupResource::where('group_id', $group->id)->pluck('id')->all())->toBe($ids)
        ->and($resource->fresh()->working_copy['title'])->toBe('Our own guide')
        ->and(DB::table('group_resource_revisions')->count())->toBe($revisionCount)
        ->and($group->fresh()->features->resource_hub_initialized_at->equalTo($marker))->toBeTrue()
        ->and(GroupResourceImage::where('group_id', $group->id)->count())->toBe(1);
});

it('preserves a customized Home when a library has no initialization marker', function () {
    $home = GroupResource::where('group_id', $this->group->id)->sole();
    $home->publishedRevision->update(['snapshot' => array_replace($home->publishedRevision->snapshot, ['description' => 'Our custom Home'])]);
    $resources = GroupResource::where('group_id', $this->group->id)->get()->toArray();
    $homeSnapshot = $home->publishedRevision->fresh()->snapshot;
    $this->put($this->settingsUrl, starter_settings($this->group))->assertSessionHasNoErrors();
    expect(GroupResource::where('group_id', $this->group->id)->get()->toArray())->toBe($resources)
        ->and($home->publishedRevision->fresh()->snapshot)->toBe($homeSnapshot)
        ->and(GroupResourceImage::count())->toBe(0)
        ->and($this->group->fresh()->features->resource_hub_initialized_at)->not->toBeNull();
});

it('rolls back activation and removes the uploaded sample when initialization fails', function () {
    $this->partialMock(ResourceStarterContent::class, function ($mock) {
        $mock->shouldReceive('resources')->once()->andThrow(new RuntimeException('Starter content failed.'));
    });
    $this->withoutExceptionHandling();
    expect(fn () => $this->put($this->settingsUrl, starter_settings($this->group)))
        ->toThrow(RuntimeException::class, 'Starter content failed.');
    expect($this->group->fresh()->features->resource_hub_enabled)->toBeFalse()
        ->and($this->group->fresh()->features->resource_hub_initialized_at)->toBeNull()
        ->and(GroupResource::where('group_id', $this->group->id)->count())->toBe(1)
        ->and(GroupResourceCollection::count())->toBe(0)
        ->and(GroupResourceImage::count())->toBe(0)
        ->and(GroupResourceLibrary::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('prevents moderators from enabling the starter library', function () {
    $member = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $member->id, 'role' => GroupMembership::ROLE_MODERATOR, 'joined_at' => now()]);
    $this->actingAs($member)->put($this->settingsUrl, starter_settings($this->group))->assertForbidden();
    expect($this->group->fresh()->features->resource_hub_enabled)->toBeFalse()
        ->and($this->group->fresh()->features->resource_hub_initialized_at)->toBeNull()
        ->and(GroupResourceCollection::count())->toBe(0);
});
