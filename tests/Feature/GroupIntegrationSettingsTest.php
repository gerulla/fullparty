<?php

use App\Models\ActivityType;
use App\Models\AuditLog;
use App\Models\DiscordUserIntegration;
use App\Models\Group;
use App\Models\GroupIntegration;
use App\Models\GroupMembership;
use App\Models\User;
use App\Services\GroupApi\GroupApiSandbox;
use App\Services\GroupApi\MemberIntegrationSharing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['database.connections.group_api_sandbox.database' => ':memory:']);
});

it('limits key and sandbox administration to the owner and never replays keys when listing or resuming production', function () {
    $group = Group::factory()->create();
    $admin = User::factory()->create();
    $group->memberships()->create(['user_id' => $admin->id, 'role' => GroupMembership::ROLE_ADMIN, 'joined_at' => now()]);
    $new = route('groups.dashboard.integrations.store', $group);
    $input = ['name' => 'Spreadsheet', 'scopes' => ['members:read', 'discord:read']];

    $this->actingAs($admin)->postJson($new, $input)->assertForbidden();
    $this->actingAs($group->owner)->postJson($new, ['name' => 'Incomplete', 'scopes' => ['discord:read']])
        ->assertJsonValidationErrors('scopes');
    $created = $this->postJson($new, $input)->assertCreated()->assertJsonPath('environment', 'development');
    $id = $created->json('id');
    $devKey = $created->json('key');
    $integration = GroupIntegration::findOrFail($id);
    expect(Str::isUuid($integration->public_id, 4))->toBeTrue();
    expect($integration->dev_key_hash)->toBe(hash('sha256', $devKey))->and($integration->prod_key_hash)->toBeNull();

    $mock = route('groups.dashboard.integrations.mock.store', [$group, $id]);
    $activity = ActivityType::factory()->withPublishedVersion()->create(['draft_name' => ['en' => 'Everkeep (Extreme)']]);
    $unpublished = ActivityType::factory()->create();
    $inactive = ActivityType::factory()->withPublishedVersion()->create(['is_active' => false]);
    $this->postJson($mock, ['template' => $inactive->slug, 'status' => 'assigned'])->assertJsonValidationErrors('template');
    $this->postJson($mock, ['template' => $activity->slug, 'status' => 'assigned'])->assertCreated();
    $this->getJson(route('groups.dashboard.integrations.index', $group))->assertOk()
        ->assertJsonPath('integrations.0.public_id', $integration->public_id)
        ->assertJsonFragment(['label' => 'Everkeep (Extreme)', 'value' => $activity->slug])
        ->assertJsonMissing(['value' => $unpublished->slug])->assertJsonMissing(['value' => $inactive->slug])
        ->assertJsonPath('integrations.0.mock_runs.0.title', 'Everkeep (Extreme)')
        ->assertJsonPath('integrations.0.mock_runs.0.status', 'assigned')
        ->assertJsonMissingPath('integrations.0.dev_key_hash')->assertDontSee($devKey);
    $edit = route('groups.dashboard.integrations.update', [$group, $id]);
    $prod = ['mode' => 'production', 'scopes' => $input['scopes']];
    $this->putJson($edit, $prod)->assertJsonValidationErrors('confirm_member_prompt');
    $key = $this->putJson($edit, $prod + ['confirm_member_prompt' => true])->assertOk()->json('key');
    expect($key)->not->toBe($devKey)->and($integration->fresh()->prod_key_hash)->toBe(hash('sha256', $key));

    $rotate = route('groups.dashboard.integrations.key', [$group, $id, 'production']);
    $rotated = $this->postJson($rotate)->assertOk()->json('key');
    expect($integration->fresh()->public_id)->toBe($integration->public_id);
    expect($integration->fresh()->prod_key_hash)->toBe(hash('sha256', $rotated))->not->toBe(hash('sha256', $key));
    $this->deleteJson($rotate)->assertOk();
    $this->putJson($edit, ['mode' => 'development', 'scopes' => $input['scopes']])->assertOk();
    $this->putJson($edit, $prod + ['confirm_member_prompt' => true])->assertOk()->assertJsonPath('key', null);
    expect($integration->fresh()->prod_key_hash)->toBeNull()->and($integration->fresh()->dev_key_hash)->toBe(hash('sha256', $devKey));

    $other = Group::factory()->create();
    $this->actingAs($other->owner)->postJson(route('groups.dashboard.integrations.key', [$other, $id, 'development']))->assertNotFound();
    $this->actingAs($admin)->postJson($mock, ['template' => 'full-party', 'status' => 'complete'])->assertForbidden();
});

it('lets only the owner delete one integration, invalidating both keys and clearing its consents and sandbox', function () {
    $group = Group::factory()->create();
    $admin = User::factory()->create();
    $group->memberships()->create(['user_id' => $admin->id, 'role' => GroupMembership::ROLE_ADMIN, 'joined_at' => now()]);
    $store = route('groups.dashboard.integrations.store', $group);
    $scopes = ['group:read', 'members:read', 'discord:read'];
    $this->actingAs($group->owner);
    $created = $this->postJson($store, ['name' => 'Raid sheet', 'scopes' => $scopes])->assertCreated();
    $integration = GroupIntegration::findOrFail($created->json('id'));
    $other = $this->postJson($store, ['name' => 'Calendar', 'scopes' => $scopes])->assertCreated();
    $production = $this->putJson(route('groups.dashboard.integrations.update', [$group, $integration->id]),
        ['mode' => 'production', 'scopes' => $scopes, 'confirm_member_prompt' => true])->assertOk();
    $integration->consents()->create(['user_id' => $admin->id, 'granted' => true, 'decided_at' => now(), 'wording_version' => '1']);
    $activity = ActivityType::factory()->withPublishedVersion()->create();
    $sandbox = app(GroupApiSandbox::class);
    $sandbox->addRun($integration, $activity->slug, 'scheduled');
    $delete = route('groups.dashboard.integrations.destroy', [$group, $integration->id]);
    $this->actingAs($admin)->deleteJson($delete)->assertForbidden();
    $foreign = Group::factory()->create();
    $this->actingAs($foreign->owner)->deleteJson(route('groups.dashboard.integrations.destroy', [$foreign, $integration->id]))->assertNotFound();
    $this->actingAs($group->owner)->deleteJson($delete)->assertOk();

    $this->assertModelMissing($integration);
    $this->assertDatabaseMissing('group_integration_consents', ['group_integration_id' => $integration->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'group.integration.deleted', 'subject_id' => $integration->id, 'actor_user_id' => $group->owner_id]);
    expect($sandbox->runs($integration)->exists())->toBeFalse();
    $api = 'http://'.config('integration_api.docs_host').'/api/group/v1/group';
    foreach ([$created, $production] as $issued) {
        $this->getJson($api, ['Authorization' => 'Bearer '.$issued->json('key')])->assertUnauthorized();
    }
    $this->getJson($api, ['Authorization' => 'Bearer '.$other->json('key')])->assertOk();
});

it('asks eligible linked members after joining, remembers separate decisions and permits withdrawal while paused', function () {
    $group = Group::factory()->open()->create();
    $member = User::factory()->create();
    $first = GroupIntegration::create(['group_id' => $group->id, 'name' => 'First', 'mode' => 'production', 'scopes' => ['members:read', 'discord:read']]);
    $second = GroupIntegration::create(['group_id' => $group->id, 'name' => 'Second', 'mode' => 'development', 'scopes' => $first->scopes]);
    $sharing = app(MemberIntegrationSharing::class);
    expect($sharing->next($member))->toBeNull();
    $this->actingAs($member)->post(route('groups.join', $group))->assertRedirect();
    expect($sharing->next($member))->toBeNull();
    DiscordUserIntegration::create(['user_id' => $member->id, 'discord_user_id' => '998877', 'username' => 'Example', 'user_app_installed_at' => now()]);
    $this->get(route('groups.dashboard', $group))->assertOk()->assertInertia(fn (Assert $page) => $page->where('integrationConsent.id', $first->id));
    $decide = fn ($id) => route('groups.dashboard.sharing.update', [$group, $id]);
    $this->putJson($decide($first->id), ['granted' => false])->assertOk()->assertJsonPath('next', null);
    expect($group->fresh()->hasMember($member->id))->toBeTrue();
    $this->putJson($decide($second->id), ['granted' => true])->assertConflict();
    $second->update(['mode' => 'production']);
    $this->get(route('legal.privacy'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('integrationConsent.id', $second->id));
    $this->putJson($decide($second->id), ['granted' => true])->assertOk()->assertJsonPath('next', null);

    $second->update(['mode' => 'development']);
    $this->putJson($decide($second->id), ['granted' => false])->assertOk();
    $second->update(['mode' => 'production']);
    expect($sharing->next($member))->toBeNull();
    $this->getJson(route('groups.dashboard.sharing', $group))->assertOk()->assertJsonCount(2, 'choices')
        ->assertJsonPath('choices.0.granted', false)->assertJsonPath('choices.1.granted', false);
    expect(AuditLog::where('action', 'user.integration.discord_sharing')->where('subject_id', $second->id)
        ->where('actor_user_id', $member->id)->orderBy('id')->get()->pluck('metadata.granted')->all())->toBe([true, false]);
    $this->assertDatabaseHas('group_integration_consents', ['group_integration_id' => $second->id, 'user_id' => $member->id,
        'granted' => false, 'wording_version' => MemberIntegrationSharing::WORDING_VERSION]);
});
