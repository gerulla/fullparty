<?php

use App\Models\Group;
use App\Models\GroupResource;
use App\Models\GroupResourceImage;
use App\Models\GroupResourceLibrary;
use App\Models\User;
use App\Services\Groups\Resources\ResourceAudit;
use App\Services\Groups\Resources\ResourceImageService;
use App\Services\Groups\Resources\ResourceLibraryDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function library_management_resource(Group $group): GroupResource
{
    $resource = GroupResource::factory()->create(['group_id' => $group->id, 'access_level' => 'admin', 'management_access_level' => 'admin']);
    $revision = $resource->revisions()->create(['editor' => ['name' => 'Editor'], 'snapshot' => ['title' => 'Internal resource', 'access_level' => 'admin'], 'summary' => 'Initial version.', 'state' => 'published']);
    $pending = $resource->revisions()->create(['editor' => ['name' => 'Editor'], 'snapshot' => ['title' => 'Pending version'], 'summary' => 'Pending changes.', 'state' => 'pending']);
    $resource->update(['status' => 'published', 'published_revision_id' => $revision->id, 'pending_revision_id' => $pending->id]);
    $resource->commands()->create(['group_id' => $group->id, 'name' => 'command-'.$resource->id, 'enabled' => true, 'embed' => ['title' => 'Bot command']]);
    DB::table('group_resource_slugs')->insert(['group_id' => $group->id, 'resource_id' => $resource->id, 'slug' => $resource->slug]);

    return $resource;
}

function library_management_image(Group $group, ?GroupResource $resource): GroupResourceImage
{
    $uuid = (string) Str::uuid();
    $path = "group-resources/{$group->id}/{$uuid}.png";
    Storage::disk('local')->put($path, 'image-data');

    return GroupResourceImage::create([
        'uuid' => $uuid, 'group_id' => $group->id, 'resource_id' => $resource?->id,
        'access_level' => 'admin', 'path' => $path, 'mime_type' => 'image/png',
        'width' => 1, 'height' => 1, 'size_bytes' => 10, 'alt_text' => '',
    ]);
}

beforeEach(function () {
    $this->group = Group::factory()->create();
    $this->group->features()->update(['resource_hub_enabled' => true]);
    $this->actingAs($this->group->owner);
    Storage::fake('local');
    $this->settingsUrl = route('groups.dashboard.resources.library.update', $this->group);
    $this->deleteUrl = route('groups.dashboard.resources.library.resources.destroy', $this->group);
});

it('does not change existing visibility when applying the new database default', function () {
    $library = GroupResourceLibrary::create(['group_id' => $this->group->id, 'visibility' => 'private']);
    $migration = require database_path('migrations/2026_09_10_001500_default_new_resource_libraries_to_public.php');
    $migration->up();
    expect($library->fresh()->visibility)->toBe('private');
});

it('ignores customization submitted with group-only visibility without losing saved branding', function () {
    $saved = ['title' => 'Keep this title', 'introduction' => 'Keep this introduction.', 'accent_color' => '#123456', 'links' => [['label' => 'Website', 'url' => 'https://example.com']]];
    $library = GroupResourceLibrary::create(['group_id' => $this->group->id, 'customization' => $saved]);
    $this->putJson($this->settingsUrl, ['visibility' => 'private', 'customization' => ['title' => str_repeat('x', 500), 'accent_color' => 'invalid']])
        ->assertOk()->assertJsonPath('data.visibility', 'private')->assertJsonPath('data.customization.title', $saved['title']);
    expect($library->fresh()->customization)->toBe($saved);
    $this->putJson($this->settingsUrl, ['visibility' => 'public'])->assertOk()->assertJsonPath('data.customization.links', $saved['links']);
    $this->assertDatabaseHas('audit_logs', ['action' => 'group.resources.settings_updated']);
});

it('returns precise customization errors and leaves settings unchanged on failure', function () {
    $library = GroupResourceLibrary::create(['group_id' => $this->group->id, 'customization' => ['title' => 'Keep me']]);
    $this->putJson($this->settingsUrl, ['visibility' => 'public', 'customization' => [
        'title' => str_repeat('x', 161), 'introduction' => str_repeat('x', 2001),
        'banner_focal_x' => -1, 'banner_focal_y' => 101, 'accent_color' => '#oops', 'appearance' => 'rainbow',
        'links' => array_fill(0, 9, ['label' => '', 'url' => 'javascript:alert(1)']),
    ]])->assertUnprocessable()->assertJsonValidationErrors([
        'customization.title', 'customization.introduction', 'customization.banner_focal_x', 'customization.banner_focal_y',
        'customization.accent_color', 'customization.appearance', 'customization.links', 'customization.links.0.label', 'customization.links.0.url',
    ]);
    $this->putJson($this->settingsUrl, ['visibility' => 'public', 'customization' => ['css' => 'body { display: none }']])->assertUnprocessable();
    $otherImage = library_management_image(Group::factory()->create(), null);
    $this->putJson($this->settingsUrl, ['visibility' => 'public', 'customization' => [
        'banner_image_id' => $otherImage->uuid, 'logo_image_id' => $otherImage->uuid, 'sharing_image_id' => (string) Str::uuid(),
    ]])->assertUnprocessable()->assertJsonValidationErrors([
        'customization.banner_image_id', 'customization.logo_image_id', 'customization.sharing_image_id',
    ]);
    expect($library->fresh()->customization)->toBe(['title' => 'Keep me']);
});

it('deletes resources and nested collections while preserving all uploads branding and other groups', function () {
    $resource = library_management_resource($this->group);
    $draft = GroupResource::factory()->create(['group_id' => $this->group->id, 'status' => 'draft', 'editing_expires_at' => now()->addMinutes(10)]);
    $archived = GroupResource::factory()->create(['group_id' => $this->group->id, 'status' => 'archived']);
    $draft->collection->update(['parent_id' => $resource->collection_id]);
    $archived->collection->update(['parent_id' => $draft->collection_id]);
    $image = library_management_image($this->group, $resource);
    $branding = library_management_image($this->group, null);
    $upload = library_management_image($this->group, null);
    $upload->update(['library_upload' => true]);
    $unused = library_management_image($this->group, null);
    $images = collect([$image, $branding, $upload, $unused]);
    $library = GroupResourceLibrary::create(['group_id' => $this->group->id, 'visibility' => 'private', 'storage_used_bytes' => 40, 'customization' => ['title' => 'Keep this', 'logo_image_id' => $branding->uuid, 'start_resource_id' => $resource->id]]);
    $otherResource = library_management_resource(Group::factory()->create());
    $otherImage = library_management_image($otherResource->group, $otherResource);

    $this->deleteJson($this->deleteUrl, ['confirmation' => 'yes'])->assertUnprocessable()->assertJsonValidationErrors('confirmation');
    $this->assertDatabaseHas('group_resources', ['id' => $resource->id]);

    $this->deleteJson($this->deleteUrl, ['confirmation' => 'i am sure'])->assertOk()->assertJsonPath('deleted_count', 3)
        ->assertJsonPath('data.visibility', 'private')->assertJsonPath('data.storage.used_bytes', 40)
        ->assertJsonPath('data.customization.title', 'Keep this')->assertJsonPath('data.customization.logo_image_id', $branding->uuid)
        ->assertJsonPath('data.customization.start_resource_id', GroupResource::where('group_id', $this->group->id)->where('is_home', true)->value('id'));

    expect(GroupResource::where('group_id', $this->group->id)->where('is_home', false)->count())->toBe(0)
        ->and($this->group->resourceCollections()->count())->toBe(0)
        ->and($library->fresh()->storage_used_bytes)->toBe(40);
    foreach (['group_resource_revisions', 'group_resource_commands', 'group_resource_slugs'] as $table) {
        $this->assertDatabaseMissing($table, ['resource_id' => $resource->id]);
        $this->assertDatabaseHas($table, ['resource_id' => $otherResource->id]);
    }
    foreach ($images as $kept) {
        $this->assertDatabaseHas('group_resource_images', ['id' => $kept->id, 'resource_id' => null, 'library_upload' => true, 'access_level' => 'admin']);
    }
    $this->assertDatabaseHas('group_resources', ['id' => $otherResource->id]);
    $this->assertDatabaseHas('group_resource_collections', ['id' => $otherResource->collection_id]);
    $this->assertDatabaseHas('group_resource_images', ['id' => $otherImage->id, 'resource_id' => $otherResource->id, 'library_upload' => false]);
    Storage::disk('local')->assertExists([...$images->pluck('path')->all(), $otherImage->path]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'group.resources.all_deleted', 'scope_id' => $this->group->id]);

    $this->get(route('groups.dashboard.resources.manage', $this->group))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('collections', 0)->has('workspace.resources', 1)->where('workspace.resources.0.is_home', true));
    $this->travel(2)->days();
    app(ResourceImageService::class)->cleanup();
    expect(GroupResourceImage::where('group_id', $this->group->id)->count())->toBe(4)
        ->and($library->fresh()->storage_used_bytes)->toBe(40);
    Storage::disk('local')->assertExists($images->pluck('path')->all());
});

it('keeps library-wide changes restricted to group admins and owners', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->deleteJson($this->deleteUrl, ['confirmation' => 'i am sure'])->assertNotFound();
    $membership = $this->group->memberships()->create(['user_id' => $user->id, 'role' => 'moderator']);
    $this->putJson($this->settingsUrl, ['visibility' => 'private'])->assertForbidden();
    $this->deleteJson($this->deleteUrl, ['confirmation' => 'i am sure'])->assertForbidden();

    $membership->update(['role' => 'admin']);
    $this->actingAs($user->fresh())->putJson($this->settingsUrl, ['visibility' => 'private'])->assertOk();
    $this->deleteJson($this->deleteUrl, ['confirmation' => 'i am sure'])->assertOk();
});

it('refuses destructive operations when the feature is disabled', function () {
    $resource = library_management_resource($this->group);
    $this->group->features()->update(['resource_hub_enabled' => false]);
    $this->deleteJson($this->deleteUrl, ['confirmation' => 'i am sure'])->assertForbidden();
    $this->assertDatabaseHas('group_resources', ['id' => $resource->id]);
});

it('rolls back deletion without removing files if the transaction fails', function () {
    $resource = library_management_resource($this->group);
    $image = library_management_image($this->group, $resource);
    GroupResourceLibrary::create(['group_id' => $this->group->id, 'storage_used_bytes' => 10]);
    $this->mock(ResourceAudit::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit failed'));

    expect(fn () => app(ResourceLibraryDeletionService::class)->deleteResources($this->group, $this->group->owner))->toThrow(RuntimeException::class, 'Audit failed');
    $this->assertDatabaseHas('group_resources', ['id' => $resource->id]);
    $this->assertDatabaseHas('group_resource_collections', ['id' => $resource->collection_id]);
    $this->assertDatabaseHas('group_resource_images', ['id' => $image->id, 'resource_id' => $resource->id, 'library_upload' => false]);
    expect(GroupResourceLibrary::where('group_id', $this->group->id)->value('storage_used_bytes'))->toBe(10);
    Storage::disk('local')->assertExists($image->path);
});
