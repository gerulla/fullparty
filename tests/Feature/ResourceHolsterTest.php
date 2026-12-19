<?php

use App\Models\Activity;
use App\Models\BozjaHolster;
use App\Models\BozjaItem;
use App\Models\Group;
use App\Models\GroupResource;
use App\Models\GroupResourceCollection;
use App\Models\GroupResourceLibrary;
use App\Models\User;
use App\Services\Groups\Resources\ResourceHolsterService;
use App\Services\RichText\RichTextDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function holster_internal_url(string $name, mixed $parameters): string
{
    return rtrim(config('app.url'), '/').route($name, $parameters, false);
}

function legacy_refill_resource(GroupResource $prepop, BozjaHolster $refill): GroupResource
{
    $resource = $prepop->replicate(['uuid', 'published_revision_id']);
    $resource->fill(['holster_id' => $refill->id, 'slug' => 'legacy-refill-'.$refill->id])->save();
    $snapshot = array_replace($resource->working_copy, ['title' => $refill->localizedName(), 'slug' => $resource->slug]);
    $revision = $resource->revisions()->create(['summary' => 'Legacy refill', 'state' => 'published', 'editor' => ['name' => 'Editor'], 'snapshot' => $snapshot]);
    $resource->update(['working_copy' => $snapshot, 'published_revision_id' => $revision->id]);
    DB::table('group_resource_slugs')->insert(['group_id' => $resource->group_id, 'resource_id' => $resource->id, 'slug' => $resource->slug]);

    return $resource;
}

beforeEach(function () {
    $this->group = Group::factory()->create();
    $this->group->features()->update(['resource_hub_enabled' => true]);
    $this->folder = GroupResourceCollection::create(['group_id' => $this->group->id, 'name' => 'Holsters', 'slug' => 'holsters']);
    $this->holster = BozjaHolster::create([
        'group_id' => $this->group->id, 'name' => ['en' => 'Moonlit tank', 'ja' => '月光タンク'],
        'notes' => 'Bring consumables', 'role' => 'tank',
        'guide' => ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Preparation']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Meet at the north gate']]],
        ]],
    ]);
    $this->library = GroupResourceLibrary::create(['group_id' => $this->group->id, 'holster_collection_id' => $this->folder->id]);
    $this->settingsUrl = holster_internal_url('groups.dashboard.resources.library.holsters.update', $this->group);
    $this->articleUrl = route('public-resources.holsters.show', ['group' => $this->group, 'holster' => $this->holster]);
});

it('lets moderators select a same-group collection and remove the listing while preserving linked metadata and original holsters', function () {
    $user = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $user->id, 'role' => 'moderator', 'joined_at' => now()]);
    $this->actingAs($user);
    $count = GroupResource::count();
    $this->putJson($this->settingsUrl, ['collection_id' => $this->folder->id])->assertOk()
        ->assertJsonPath('data.collection_id', $this->folder->id)->assertJsonPath('data.active_count', 1)
        ->assertJsonPath('data.resources', []);
    expect(GroupResource::where('holster_id', $this->holster->id)->firstOrFail()->working_copy['title'])->toBe('Moonlit tank');
    $this->putJson($this->settingsUrl, ['collection_id' => null])->assertOk()
        ->assertJsonPath('data.collection_id', null)->assertJsonPath('data.resources', []);
    expect(GroupResource::count())->toBe($count + 1)->and($this->holster->fresh()->is_active)->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['action' => 'group.resources.settings_updated']);
    $this->getJson($this->articleUrl)->assertNotFound();
});

it('rejects members and foreign collection assignments', function () {
    $this->actingAs($this->group->owner);
    $foreign = GroupResourceCollection::create(['group_id' => Group::factory()->create()->id, 'name' => 'Foreign', 'slug' => 'foreign']);
    $this->putJson($this->settingsUrl, ['collection_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('collection_id');
    $member = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $member->id, 'role' => 'member', 'joined_at' => now()]);
    $this->actingAs($member)->putJson($this->settingsUrl, ['collection_id' => null])->assertForbidden();
    expect($this->library->fresh()->holster_collection_id)->toBe($this->folder->id);
});

it('previews only the assigned run loadout and links to a readable nonempty guide', function () {
    $run = Activity::factory()->for($this->group)->create(['status' => Activity::STATUS_SCHEDULED]);
    $slot = $run->slots()->firstOrFail();
    $slot->update(['assigned_character_id' => $run->organized_by_character_id]);
    $refill = BozjaHolster::create(['group_id' => $this->group->id, 'parent_holster_id' => $this->holster->id, 'type' => 'refill', 'name' => ['en' => 'Assigned refill']]);
    BozjaHolster::create(['group_id' => $this->group->id, 'parent_holster_id' => $this->holster->id, 'type' => 'refill', 'name' => ['en' => 'Other refill']]);
    $field = $slot->fieldValues()->create([
        'field_key' => 'assigned-holster', 'field_label' => ['en' => 'Holster'], 'field_type' => 'holster_pair',
        'source' => 'bozja_holsters', 'value' => ['prepop_id' => $this->holster->id, 'refill_id' => $refill->id],
    ]);
    $url = fn (Activity $activity) => holster_internal_url('groups.activities.holster-loadout', ['group' => $this->group, 'activity' => $activity, 'field' => $field->id]);
    $this->getJson($url($run))->assertOk()->assertJsonPath('prepop.name', 'Moonlit tank')
        ->assertJsonCount(1, 'refills')->assertJsonPath('refills.0.id', $refill->id)
        ->assertJsonPath('guide_url', $this->articleUrl)->assertJsonMissingPath('prepop.guide');

    $resource = GroupResource::where('holster_id', $this->holster->id)->firstOrFail();
    $resource->update(['access_level' => 'moderator']);
    $this->getJson($url($run))->assertOk()->assertJsonPath('guide_url', null);
    $this->actingAs($this->group->owner)->getJson($url($run))->assertOk()->assertJsonPath('guide_url',
        route('groups.dashboard.resources.holsters.show', ['group' => $this->group, 'holster' => $this->holster], false));

    $this->holster->update(['guide' => RichTextDocument::empty()]);
    $field->update(['value' => ['key' => (string) $refill->id]]);
    $this->getJson($url($run))->assertOk()->assertJsonPath('refills.0.id', $refill->id)->assertJsonPath('guide_url', null);

    $otherRun = Activity::factory()->for($this->group)->create(['status' => Activity::STATUS_SCHEDULED]);
    $this->getJson($url($otherRun))->assertNotFound();
    $run->update(['is_public' => false]);
    $this->actingAs(User::factory()->create())->getJson($url($run))->assertNotFound();
});

it('filters existing refill resources out of listings without modifying them and keeps old links working', function () {
    $refill = BozjaHolster::create(['group_id' => $this->group->id, 'parent_holster_id' => $this->holster->id, 'type' => 'refill', 'name' => ['en' => 'Legacy refill']]);
    app(ResourceHolsterService::class)->synchronize($this->group);
    $prepop = GroupResource::where('holster_id', $this->holster->id)->firstOrFail();
    $legacy = legacy_refill_resource($prepop, $refill);
    $legacy->update(['is_pinned' => true]);
    $stored = $legacy->fresh()->getRawOriginal();
    $revisions = $legacy->revisions()->get()->toArray();

    $this->getJson(route('public-resources.collections.show', ['group' => $this->group, 'collectionSlug' => 'holsters']))->assertOk()
        ->assertJsonPath('collections.0.resource_count', 1)->assertJsonPath('resources.total', 1)
        ->assertJsonPath('resources.data.0.id', $prepop->id)->assertJsonPath('reader.pinned_resources', [])
        ->assertJsonPath('reader.recent_resources.0.id', $prepop->id)->assertJsonCount(1, 'reader.recent_resources');
    $this->getJson(route('public-resources.index', $this->group).'?q=Legacy%20refill')->assertOk()->assertJsonPath('resources.total', 0);
    $this->getJson($this->articleUrl)->assertOk()->assertJsonPath('data.holster.refills.0.id', $refill->id)
        ->assertJsonPath('data.related_resources', []);
    foreach ([$legacy->uuid, $legacy->slug] as $slug) {
        $this->getJson(route('public-resources.show', ['group' => $this->group, 'slug' => $slug]))
            ->assertRedirect(route('public-resources.show', ['group' => $this->group, 'slug' => $prepop->uuid]));
    }
    $this->getJson(route('public-resources.show', ['group' => $this->group, 'slug' => $prepop->uuid]))->assertOk()
        ->assertJsonPath('data.id', $prepop->id)->assertJsonPath('data.holster.refills.0.id', $refill->id);
    $this->actingAs($this->group->owner)->get(holster_internal_url('groups.dashboard.resources.manage', $this->group))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('workspace.holsters.active_count', 1)
            ->where('workspace.holsters.resources', [])
            ->where('workspace.resources', fn ($resources) => collect($resources)->whereNotNull('holster_id')->pluck('id')->all() === [$prepop->id]));
    $this->get(holster_internal_url('groups.dashboard.resources.show', ['group' => $this->group, 'slug' => $legacy->uuid]))
        ->assertRedirect(route('groups.dashboard.resources.show', ['group' => $this->group, 'slug' => $prepop->uuid]));
    expect($legacy->fresh()->getRawOriginal())->toBe($stored)->and($legacy->revisions()->get()->toArray())->toBe($revisions);
    expect(GroupResource::where('group_id', $this->group->id)->whereNotNull('holster_id')->count())->toBe(2);

    $prepop->update(['access_level' => 'admin']);
    $this->getJson(route('public-resources.show', ['group' => $this->group, 'slug' => $legacy->uuid]))->assertNotFound();
});

it('does not create resources or expose parentless and inactive refill links', function () {
    $orphan = BozjaHolster::create(['group_id' => $this->group->id, 'type' => 'refill']);
    $inactive = BozjaHolster::create(['group_id' => $this->group->id, 'parent_holster_id' => $this->holster->id, 'type' => 'refill', 'is_active' => false]);
    foreach ([$orphan, $inactive] as $refill) {
        $this->getJson(route('public-resources.holsters.show', ['group' => $this->group, 'holster' => $refill]))->assertNotFound();
        $this->assertDatabaseMissing('group_resources', ['holster_id' => $refill->id]);
    }
});

it('allows deleting collections containing only retired refill metadata without deleting that metadata', function () {
    $refill = BozjaHolster::create(['group_id' => $this->group->id, 'parent_holster_id' => $this->holster->id, 'type' => 'refill']);
    app(ResourceHolsterService::class)->synchronize($this->group);
    $prepop = GroupResource::where('holster_id', $this->holster->id)->firstOrFail();
    $legacy = legacy_refill_resource($prepop, $refill);
    $legacy->update(['editing_user_id' => $this->group->owner_id, 'editing_expires_at' => now()->addMinutes(10)]);
    $destination = GroupResourceCollection::create(['group_id' => $this->group->id, 'name' => 'Current', 'slug' => 'current']);
    $prepop->update(['collection_id' => $destination->id]);
    $snapshot = $legacy->working_copy;
    $revisionId = $legacy->published_revision_id;

    $this->actingAs($this->group->owner)->deleteJson(holster_internal_url('groups.dashboard.resources.collections.destroy', [
        'group' => $this->group, 'collection' => $this->folder,
    ]), [])->assertNoContent();

    expect($this->folder->fresh())->toBeNull()->and($legacy->fresh()->collection_id)->toBeNull()
        ->and($legacy->fresh()->working_copy)->toBe($snapshot)->and($legacy->fresh()->published_revision_id)->toBe($revisionId)
        ->and($prepop->fresh()->collection_id)->toBe($destination->id)->and($refill->fresh())->not->toBeNull();
});

it('protects foreign holsters private libraries disabled hubs and nonmembers', function () {
    $foreign = BozjaHolster::create(['group_id' => Group::factory()->create()->id]);
    $this->getJson(route('public-resources.holsters.show', ['group' => $this->group, 'holster' => $foreign]))->assertNotFound();
    $this->library->update(['visibility' => 'private']);
    $this->getJson($this->articleUrl)->assertNotFound();
    $internal = holster_internal_url('groups.dashboard.resources.holsters.show', ['group' => $this->group, 'holster' => $this->holster]);
    $this->getJson($internal)->assertUnauthorized();
    $this->actingAs($this->group->owner)->get($internal)->assertOk();
    $this->group->features()->update(['resource_hub_enabled' => false]);
    $this->getJson($this->articleUrl)->assertNotFound();
    $this->get($internal)->assertNotFound();
    $this->putJson($this->settingsUrl, ['collection_id' => null])->assertForbidden();
});

it('moves the listing when a collection is replaced and clears it when the collection is deleted', function () {
    $destination = GroupResourceCollection::create(['group_id' => $this->group->id, 'name' => 'New', 'slug' => 'new']);
    $this->actingAs($this->group->owner)->deleteJson(holster_internal_url('groups.dashboard.resources.collections.destroy', ['group' => $this->group, 'collection' => $this->folder]), ['destination_id' => $destination->id])->assertNoContent();
    expect($this->library->fresh()->holster_collection_id)->toBe($destination->id);
    $this->getJson($this->articleUrl)->assertOk()->assertJsonPath('data.collection_id', $destination->id);
    $this->putJson($this->settingsUrl, ['collection_id' => null])->assertOk();
    $this->deleteJson(holster_internal_url('groups.dashboard.resources.collections.destroy', ['group' => $this->group, 'collection' => $destination]))->assertNoContent();
    expect($this->library->fresh()->holster_collection_id)->toBeNull()->and($this->holster->fresh())->not->toBeNull();
    $this->getJson($this->articleUrl)->assertNotFound();
});

it('keeps legacy markdown readable and sanitizes its HTML until guides are converted', function () {
    $this->holster->update(['guide' => "## Legacy guide\n\n<script>alert('x')</script>\n\n[Unsafe](javascript:alert)"]);
    $html = $this->getJson($this->articleUrl)->assertOk()->json('data.legacy_body_html');
    expect($html)->toContain('<h2>Legacy guide</h2>')->not->toContain('<script>', 'href="javascript:');
});

it('shows one pre-pop resource with every available refill including through legacy refill links', function () {
    $refill = BozjaHolster::create([
        'group_id' => $this->group->id, 'parent_holster_id' => $this->holster->id,
        'type' => 'refill', 'name' => ['en' => 'Tank refill'], 'notes' => 'Bring extra actions',
    ]);
    $item = BozjaItem::create(['key' => 'planner-action', 'category' => 'lost_actions', 'name' => ['en' => 'Lost Action'], 'classification' => 'lost_action', 'cache_weight' => 4]);
    $refill->items()->attach($item, ['quantity' => 3]);
    $alternative = BozjaHolster::create([
        'group_id' => $this->group->id, 'parent_holster_id' => $this->holster->id,
        'type' => 'refill', 'name' => ['en' => 'Alternative tank refill'], 'notes' => 'Use for progression',
    ]);
    $alternative->items()->attach($item, ['quantity' => 2]);
    foreach (['inactive', 'foreign', 'moderated'] as $hidden) {
        $hiddenRefill = BozjaHolster::create([
            'group_id' => $hidden === 'foreign' ? Group::factory()->create()->id : $this->group->id,
            'parent_holster_id' => $this->holster->id, 'type' => 'refill',
            'name' => ['en' => 'Secret refill'], 'is_active' => $hidden !== 'inactive',
        ]);
        if ($hidden === 'moderated') {
            $hiddenRefill->forceFill(['moderation_hidden_at' => now()])->save();
        }
    }
    $url = route('public-resources.holsters.show', ['group' => $this->group, 'holster' => $refill]);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('resource.holster_id', $this->holster->id)->where('resource.title', 'Moonlit tank')
        ->where('resource.holster.prepop.id', $this->holster->id)
        ->has('resource.holster.refills', 2)->where('resource.holster.refills.0.id', $refill->id)
        ->where('resource.holster.refills.0.notes', 'Bring extra actions')
        ->where('resource.holster.refills.0.capacity_used', 12)
        ->where('resource.holster.refills.0.items.0.quantity', 3)
        ->missing('resource.holster.refills.0.guide')
        ->where('resource.holster.refills.1.id', $alternative->id)
        ->where('resource.holster.refills.1.notes', 'Use for progression')
        ->where('resource.holster.refills.1.capacity_used', 8)
        ->where('resource.holster.refills.1.items.0.quantity', 2));
});

it('preserves restrictions on legacy refill metadata when showing the pre-pop resource', function (string $state) {
    $refill = BozjaHolster::create([
        'group_id' => $this->group->id, 'parent_holster_id' => $this->holster->id,
        'type' => 'refill', 'name' => ['en' => 'Visible refill'],
    ]);
    $sibling = BozjaHolster::create([
        'group_id' => $this->group->id, 'parent_holster_id' => $this->holster->id,
        'type' => 'refill', 'name' => ['en' => 'Hidden sibling'],
    ]);
    app(ResourceHolsterService::class)->synchronize($this->group);
    $legacy = legacy_refill_resource(GroupResource::where('holster_id', $this->holster->id)->firstOrFail(), $sibling);
    $legacy->update(match ($state) {
        'restricted' => ['access_level' => 'admin'],
        'moderated' => ['moderation_hidden_at' => now()],
    });

    $this->getJson(route('public-resources.holsters.show', ['group' => $this->group, 'holster' => $refill]))
        ->assertOk()->assertJsonCount(1, 'data.holster.refills')
        ->assertJsonPath('data.holster.refills.0.id', $refill->id)
        ->assertDontSee('Hidden sibling');
})->with(['restricted', 'moderated']);
