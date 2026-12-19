<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\AuditLog;
use App\Models\BozjaItem;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\GroupResource;
use App\Models\User;
use App\Services\Groups\GroupActivityAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function createFeedAuditLog(Group $group, array $attributes = []): AuditLog
{
    return AuditLog::create(array_merge([
        'scope_type' => 'group',
        'scope_id' => $group->id,
        'action' => 'group.activity.updated',
        'severity' => 'info',
        'message' => 'audit_log.events.group.activity.updated',
        'created_at' => '2026-08-03 18:00:00',
        'metadata' => [],
    ], $attributes));
}

it('keeps stable group audit cursors when new events arrive', function () {
    $user = User::factory()->create();
    $group = Group::factory()->create(['owner_id' => $user->id]);
    $ids = collect(range(1, 41))->map(fn () => createFeedAuditLog($group)->id)->reverse()->values();
    $url = route('groups.dashboard.audit-log.data', ['locale' => 'en', 'group' => $group]);

    $this->actingAs($user);
    $response = $this->getJson($url)->assertOk()
        ->assertJsonCount(40, 'auditLogs')->assertJsonPath('auditLogs.0.id', $ids[0])
        ->assertJsonPath('auditLogs.39.id', $ids[39]);
    $cursor = $response->json('nextCursor');
    expect($cursor)->toBeString();

    // A new event must not shift the next page or duplicate existing rows.
    createFeedAuditLog($group, ['created_at' => '2026-08-04 18:00:00']);
    $this->getJson($url.'?'.http_build_query(['cursor' => $cursor]))
        ->assertOk()->assertJsonCount(1, 'auditLogs')
        ->assertJsonPath('auditLogs.0.id', $ids[40])
        ->assertJsonPath('nextCursor', null)
        ->assertJsonMissingPath('filters');
});

it('filters the full admin audit history beyond the first page', function () {
    $actor = User::factory()->create(['is_admin' => true, 'name' => 'Audit Moderator']);
    $group = Group::factory()->create(['owner_id' => $actor->id]);
    $match = createFeedAuditLog($group, [
        'action' => 'group.activity.created', 'severity' => 'moderation_change',
        'message' => 'audit_log.events.group.activity.created',
        'actor_user_id' => $actor->id, 'metadata' => ['activity_title' => 'Specific older run'],
    ]);
    $other = Group::factory()->create();
    foreach (range(1, 40) as $index) {
        createFeedAuditLog($other, ['created_at' => '2026-08-04 18:00:00']);
    }
    $url = route('admin.audit-log', ['locale' => 'en']);
    $this->actingAs($actor)->get($url)->assertInertia(fn (Assert $page) => $page
        ->has('auditLogs', 40)->has('filters.groups', 2)->has('filters.actions', 2)->has('filters.severities', 2));
    $this->getJson($url.'?group='.$group->id)->assertOk()
        ->assertJsonCount(1, 'auditLogs')->assertJsonPath('auditLogs.0.id', $match->id);
    $this->getJson($url.'?'.http_build_query([
        'search' => 'SPECIFIC OLDER', 'action' => $match->action, 'severity' => $match->severity,
        'user' => $actor->id, 'afterDate' => '2026-08-03', 'beforeDate' => '2026-08-03',
    ]))->assertOk()->assertJsonCount(1, 'auditLogs')->assertJsonPath('auditLogs.0.id', $match->id);
    $this->getJson($url.'?search=Audit%20Moderator')
        ->assertOk()->assertJsonCount(1, 'auditLogs');
    $translatedTitle = __('audit_log.events.group.activity.created');
    $this->getJson($url.'?'.http_build_query(['search' => $translatedTitle]))
        ->assertOk()->assertJsonCount(1, 'auditLogs')->assertJsonPath('auditLogs.0.id', $match->id);
    $this->getJson($url.'?user=__system__&beforeDate=2026-08-03')
        ->assertOk()->assertJsonCount(0, 'auditLogs');
});

it('filters global events by their recorded scope and presents protected catalog details on demand', function () {
    $group = Group::factory()->create();
    $item = BozjaItem::create([
        'key' => 'test-banner', 'category' => 'banners', 'classification' => 'banner',
        'name' => ['en' => 'Test banner', 'de' => 'Testbanner'],
    ]);
    $log = createFeedAuditLog($group, [
        'scope_type' => 'admin', 'scope_id' => null, 'action' => 'custom.catalog.revised',
        'message' => 'custom.catalog.revised', 'subject_type' => BozjaItem::class, 'subject_id' => $item->id,
        'metadata' => [
            'changes' => ['access_key' => ['old' => 'hidden-example', 'new' => 'hidden-updated']],
            'configuration' => ['enabled' => true, 'nested_secret' => 'hidden-nested'],
        ],
    ]);
    createFeedAuditLog($group, ['subject_type' => BozjaItem::class, 'subject_id' => $item->id]);
    $feed = route('admin.audit-log', ['locale' => 'en']);
    $detail = route('admin.audit-log.show', ['locale' => 'en', 'auditLog' => $log]);
    $this->actingAs($group->owner)->getJson($detail)->assertForbidden();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson($feed.'?scope=admin&search=Test%20banner')
        ->assertOk()->assertJsonCount(1, 'auditLogs')->assertJsonPath('auditLogs.0.id', $log->id)
        ->assertJsonPath('auditLogs.0.subject.name', 'Test banner')->assertJsonPath('auditLogs.0.change_count', 0)
        ->assertJsonMissingPath('auditLogs.0.facts')->assertJsonMissingPath('auditLogs.0.search_text');
    $response = $this->getJson($detail)->assertOk()->assertJsonPath('event.title', 'Custom Catalog Revised')
        ->assertJsonCount(0, 'event.formatted_changes')->assertJsonCount(1, 'event.facts.0.value.value')
        ->assertJsonPath('event.facts.0.value.value.0.value', ['type' => 'boolean', 'value' => true]);
    expect($response->getContent())->not->toContain('hidden-');
    $this->getJson($feed.'?search=hidden-nested')->assertOk()->assertJsonCount(0, 'auditLogs');
});

it('filters exact runs and keeps run options and records inside their group', function () {
    $group = Group::factory()->create();
    $otherGroup = Group::factory()->create();
    $run = Activity::factory()->create(['group_id' => $group->id, 'title' => 'Repeated title']);
    $otherRun = Activity::factory()->create(['group_id' => $group->id, 'title' => $run->title]);
    $foreignRun = Activity::factory()->create(['group_id' => $otherGroup->id]);
    $direct = createFeedAuditLog($group, ['subject_type' => Activity::class, 'subject_id' => $run->id]);
    $metadata = createFeedAuditLog($group, [
        'subject_type' => User::class, 'subject_id' => $group->owner_id,
        'metadata' => ['activity_id' => $run->id, 'activity_title' => $run->title],
    ]);
    $application = ActivityApplication::factory()->create(['activity_id' => $run->id]);
    $legacy = createFeedAuditLog($group, ['subject_type' => ActivityApplication::class, 'subject_id' => $application->id]);
    createFeedAuditLog($group, ['metadata' => ['activity_id' => $otherRun->id, 'activity_title' => $run->title]]);
    createFeedAuditLog($group, ['metadata' => ['activity_title' => $run->title]]);
    createFeedAuditLog($otherGroup, ['metadata' => ['activity_id' => $run->id]]);
    $url = route('groups.dashboard.audit-log.data', ['locale' => 'en', 'group' => $group]);

    $result = $this->actingAs($group->owner)->getJson($url.'?activity='.$run->id.'&include_options=1')
        ->assertOk()->assertJsonCount(3, 'auditLogs')->assertJsonCount(2, 'filters.activities');
    expect(collect($result->json('filters.activities'))->pluck('value')->sort()->values()->all())
        ->toBe(collect([(string) $run->id, (string) $otherRun->id])->sort()->values()->all());
    expect(collect($result->json('auditLogs'))->pluck('id')->all())->toBe([$legacy->id, $metadata->id, $direct->id]);
    $this->getJson($url.'?activity='.$foreignRun->id)->assertUnprocessable()->assertJsonValidationErrors('activity');
});

it('records the exact run for application audit events even when the subject is a user', function () {
    $run = Activity::factory()->create();
    $application = ActivityApplication::factory()->create(['activity_id' => $run->id]);
    app(GroupActivityAuditService::class)->logApplicationSubmitted($application, $application->user);

    $log = AuditLog::query()->where('action', 'group.activity.application.submitted')->sole();
    expect($log->subject_type)->toBe(User::class)
        ->and($log->metadata['activity_id'])->toBe($run->id);
});

it('protects both html and incremental audit requests', function () {
    $member = User::factory()->create();
    $group = Group::factory()->withMember($member, GroupMembership::ROLE_MEMBER)->create();
    $groupUrl = route('groups.dashboard.audit-log.data', ['locale' => 'en', 'group' => $group]);
    $adminUrl = route('admin.audit-log', ['locale' => 'en']);
    foreach ([$groupUrl, $adminUrl] as $url) {
        $this->actingAs($member)->get($url)->assertForbidden();
        $this->getJson($url)->assertForbidden();
        $this->getJson($url.'?include_options=1')->assertForbidden();
    }
});

it('keeps list entries light and presents recorded run changes only when their details are requested', function () {
    $group = Group::factory()->create();
    $run = Activity::factory()->create(['group_id' => $group->id, 'title' => 'Current run title']);
    $log = createFeedAuditLog($group, [
        'actor_user_id' => $group->owner_id,
        'subject_type' => Activity::class, 'subject_id' => $run->id,
        'metadata' => [
            'activity_id' => $run->id, 'activity_title' => 'Recorded <run> title',
            'changes' => [
                'starts_at' => ['old' => '2026-08-03T18:00:00Z', 'new' => '2026-08-03T19:00:00Z'],
                'duration_hours' => ['old' => 3, 'new' => 4],
                'is_public' => ['old' => true, 'new' => false],
            ],
            'application_status' => 'on_bench',
            'invite_token' => 'never-return-this-token',
            'assignment' => ['role' => 'moderator', 'enabled' => true],
        ],
    ]);
    $listUrl = route('groups.dashboard.audit-log.data', ['locale' => 'en', 'group' => $group]);
    $detailUrl = route('groups.dashboard.audit-log.show', ['locale' => 'en', 'group' => $group, 'auditLog' => $log]);
    $this->actingAs($group->owner)->getJson($listUrl)->assertOk()
        ->assertJsonPath('auditLogs.0.changes', [])->assertJsonPath('auditLogs.0.change_count', 3)
        ->assertJsonMissingPath('auditLogs.0.facts')->assertJsonMissingPath('auditLogs.0.formatted_changes')
        ->assertJsonPath('auditLogs.0.category', 'runs')->assertJsonPath('auditLogs.0.icon', 'i-lucide-calendar-clock')
        ->assertJsonPath('auditLogs.0.summary_parts.2', ['kind' => 'activity', 'text' => 'Recorded <run> title'])
        ->assertJsonPath('auditLogs.0.summary_parts.4.display_value', ['type' => 'datetime', 'value' => '2026-08-03T18:00:00+00:00']);
    $response = $this->getJson($detailUrl)->assertOk()
        ->assertJsonPath('event.activity.title', 'Recorded <run> title')
        ->assertJsonPath('event.activity.url', route('groups.dashboard.activities.show', ['locale' => 'en', 'group' => $group, 'activity' => $run]))
        ->assertJsonCount(3, 'event.formatted_changes');
    $changes = collect($response->json('event.formatted_changes'))->keyBy('key');
    $facts = collect($response->json('event.facts'))->keyBy('key');
    expect($changes['starts_at']['old_value'])->toBe(['type' => 'datetime', 'value' => '2026-08-03T18:00:00+00:00'])
        ->and($changes['duration_hours']['new_value'])->toBe(['type' => 'duration', 'value' => 4])
        ->and($changes['is_public']['new_value'])->toBe(['type' => 'boolean', 'value' => false])
        ->and($facts['application_status']['value'])->toBe(['type' => 'text', 'value' => 'On Bench'])
        ->and($facts['assignment']['value']['type'])->toBe('object');
    expect($response->getContent())->not->toContain('never-return-this-token');

    $run->delete();
    $this->getJson($detailUrl)->assertOk()->assertJsonPath('event.activity.title', 'Recorded <run> title')
        ->assertJsonPath('event.activity.url', null)->assertJsonPath('event.subject.id', $run->id);
});

it('scopes event details to moderators of the requested group and preserves resource confidentiality', function () {
    $group = Group::factory()->create();
    $other = Group::factory()->create();
    $member = User::factory()->create();
    $group->memberships()->create(['user_id' => $member->id, 'role' => GroupMembership::ROLE_MEMBER, 'joined_at' => now()]);
    $foreign = createFeedAuditLog($other);
    $url = fn ($log) => route('groups.dashboard.audit-log.show', ['locale' => 'en', 'group' => $group, 'auditLog' => $log]);
    $this->actingAs($group->owner)->getJson($url($foreign))->assertNotFound();
    $foreignRun = Activity::factory()->create(['group_id' => $other->id, 'title' => 'Foreign group private run']);
    $foreignReference = createFeedAuditLog($group, ['subject_type' => Activity::class, 'subject_id' => $foreignRun->id]);
    $foreignResponse = $this->getJson($url($foreignReference))->assertOk()->assertJsonPath('event.activity.url', null);
    expect($foreignResponse->getContent())->not->toContain('Foreign group private run');
    $group->features()->update(['resource_hub_enabled' => true]);
    $moderator = User::factory()->create();
    $group->memberships()->create(['user_id' => $moderator->id, 'role' => GroupMembership::ROLE_MODERATOR, 'joined_at' => now()]);
    $resource = GroupResource::factory()->create([
        'group_id' => $group->id, 'access_level' => 'admin', 'management_access_level' => 'admin',
        'working_copy' => ['title' => 'Restricted resource title', 'access_level' => 'admin'],
    ]);
    $log = createFeedAuditLog($group, [
        'action' => 'group.resources.publish', 'message' => 'audit_log.events.group.resources.publish',
        'subject_type' => $resource::class, 'subject_id' => $resource->id,
        'metadata' => ['title' => 'Restricted resource title', 'changes' => ['body' => ['old' => '', 'new' => 'Private resource body']]],
    ]);
    $this->actingAs($member)->getJson($url($log))->assertForbidden();
    $response = $this->actingAs($moderator)->getJson($url($log))->assertOk()
        ->assertJsonPath('event.resource', null)->assertJsonPath('event.category', 'resources')->assertJsonPath('event.facts', [])
        ->assertJsonPath('event.formatted_changes', [])->assertJsonPath('event.change_count', 0);
    expect($response->getContent())->not->toContain('Restricted resource title', 'Private resource body');
    $this->getJson(route('groups.dashboard.audit-log.data', ['locale' => 'en', 'group' => $group, 'search' => 'Restricted resource title']))
        ->assertOk()->assertJsonCount(0, 'auditLogs');
    $allowed = $this->actingAs($group->owner)->getJson($url($log))->assertOk()
        ->assertJsonPath('event.resource.id', $resource->id)
        ->assertJsonPath('event.resource.title', 'Restricted resource title')
        ->assertJsonPath('event.resource.url', fn ($url) => is_string($url) && str_contains($url, $group->slug));
    expect($allowed->getContent())->not->toContain('Private resource body');
});

it('combines category filtering with complete local-day boundaries across a daylight saving change', function () {
    $group = Group::factory()->create();
    $first = createFeedAuditLog($group, ['created_at' => '2026-03-29 00:00:00']);
    $last = createFeedAuditLog($group, ['created_at' => '2026-03-29 22:59:59']);
    createFeedAuditLog($group, ['created_at' => '2026-03-29 23:00:00']);
    createFeedAuditLog($group, ['created_at' => '2026-03-28 23:59:59']);
    $member = createFeedAuditLog($group, ['created_at' => '2026-03-29 12:00:00', 'action' => 'group.member.joined']);
    $settings = createFeedAuditLog($group, ['created_at' => '2026-03-29 12:00:00', 'action' => 'group.updated']);
    $url = route('groups.dashboard.audit-log.data', ['locale' => 'en', 'group' => $group]);
    $params = ['afterDate' => '2026-03-29', 'beforeDate' => '2026-03-29', 'timezone' => 'Europe/London'];
    $this->actingAs($group->owner)->getJson($url.'?'.http_build_query([...$params, 'category' => 'runs']))
        ->assertOk()->assertJsonCount(2, 'auditLogs')->assertJsonPath('auditLogs.0.id', $last->id)->assertJsonPath('auditLogs.1.id', $first->id);
    $this->getJson($url.'?'.http_build_query([...$params, 'category' => 'members']))
        ->assertOk()->assertJsonCount(1, 'auditLogs')->assertJsonPath('auditLogs.0.id', $member->id);
    $this->getJson($url.'?'.http_build_query([...$params, 'category' => 'settings']))
        ->assertOk()->assertJsonCount(1, 'auditLogs')->assertJsonPath('auditLogs.0.id', $settings->id);
    $this->getJson($url.'?category=unknown&timezone=invalid')->assertUnprocessable()->assertJsonValidationErrors(['category', 'timezone']);
});
