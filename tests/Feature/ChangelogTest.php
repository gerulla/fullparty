<?php

use App\Models\AuditLog;
use App\Models\ChangelogEntry;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Changelog\ChangelogReader;
use App\Services\Changelog\ChangelogService;
use App\Services\Changelog\ChangelogVersions;
use App\Services\DeploymentVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function changelog_test_payload(string $mode = 'current'): array
{
    return [
        'revision' => 1,
        'version_mode' => $mode,
        'version_context' => app(ChangelogVersions::class)->choices(),
        'translations' => ['en' => [
            'title' => 'A better FullParty',
            'body' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'New features and fixes.']]]]],
        ]],
    ];
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->releaseVersion = 'v1.6.4';
    $this->releaseCommit = 'release-commit';
    $this->partialMock(DeploymentVersion::class, function ($mock) {
        $mock->shouldReceive('metadata')->andReturnUsing(fn () => ['version' => $this->releaseVersion, 'commit' => $this->releaseCommit, 'deployed_at' => null]);
    });
    $this->admin = User::factory()->admin()->create();
});

it('allows admins to create a draft using deployed version metadata and records an audit event', function () {
    $this->actingAs($this->admin);
    $invalid = changelog_test_payload();
    $invalid['translations']['en']['body']['content'][0]['content'][0]['marks'] = [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]];
    $this->postJson(route('admin.changelog.store'), $invalid)->assertUnprocessable();
    $this->post(route('admin.changelog.store'), changelog_test_payload())->assertRedirect();
    $entry = ChangelogEntry::firstOrFail();
    expect($entry->version_to)->toBe('1.6.4')->and($entry->commit)->toBe('release-commit')->and($entry->is_published)->toBeFalse();
    expect(AuditLog::where('action', 'admin.changelog.created')->where('actor_user_id', $this->admin->id)->exists())->toBeTrue();
    $this->getJson(route('changelog.latest'))->assertExactJson(['entry' => null]);
    $this->getJson(route('changelog.show', $entry))->assertNotFound();
    $this->getJson(route('changelog.index'))->assertJsonCount(0, 'data');
});

it('requires admin permission for every administration endpoint', function () {
    $entry = app(ChangelogService::class)->save($this->admin, changelog_test_payload());
    $this->actingAs(User::factory()->create());
    foreach (['index', 'create', 'edit'] as $action) {
        $this->getJson(route('admin.changelog.'.$action, $action === 'edit' ? $entry : []))->assertForbidden();
    }
    $this->postJson(route('admin.changelog.store'), changelog_test_payload())->assertForbidden();
    $this->putJson(route('admin.changelog.update', $entry), changelog_test_payload())->assertForbidden();
    foreach (['publish', 'unpublish'] as $action) {
        $this->postJson(route('admin.changelog.'.$action, $entry), ['revision' => 1])->assertForbidden();
    }
    $this->assertDatabaseCount('changelog_entries', 1);
});

it('rejects fabricated versions, development builds, and first-entry ranges', function () {
    $this->actingAs($this->admin);
    $data = changelog_test_payload();
    $data['version_context']['current_version'] = '99.0.0';
    $this->postJson(route('admin.changelog.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('version_mode');
    $this->postJson(route('admin.changelog.store'), changelog_test_payload('since_last'))->assertUnprocessable()->assertJsonValidationErrors('version_mode');
    $this->releaseVersion = 'dev';
    $this->postJson(route('admin.changelog.store'), changelog_test_payload())->assertUnprocessable()->assertJsonValidationErrors('version_mode');
    $this->assertDatabaseCount('changelog_entries', 0);
});

it('publishes saved content for guests, tracks reads per account, and preserves read state when viewing older entries', function () {
    $service = app(ChangelogService::class);
    $older = $service->save($this->admin, changelog_test_payload());
    $service->visibility($this->admin, $older, 1, true);
    $this->releaseVersion = '1.6.5';
    $entry = $service->save($this->admin, changelog_test_payload('since_last'));
    $this->actingAs($this->admin)->post(route('admin.changelog.publish', $entry), ['revision' => 1])->assertRedirect();
    expect($entry->fresh()->version_from)->toBe('1.6.4');
    auth()->logout();
    $this->getJson(route('changelog.latest'))->assertOk()->assertJsonPath('entry.id', $entry->id)->assertJsonPath('entry.version_to', '1.6.5')->assertJsonMissingPath('entry.created_by');
    $this->postJson(route('changelog.read', $entry))->assertUnauthorized();
    $user = User::factory()->create();
    $reader = app(ChangelogReader::class);
    expect($reader->summary($user)['unread'])->toBeTrue();
    $this->actingAs($user)->postJson(route('changelog.read', $entry))->assertNoContent();
    $this->postJson(route('changelog.read', $older))->assertNoContent();
    expect($reader->summary($user)['unread'])->toBeFalse()->and($reader->summary($this->admin)['unread'])->toBeTrue();
});

it('requires explicit review and saving when deployment or latest published entry changes', function () {
    $service = app(ChangelogService::class);
    $entry = $service->save($this->admin, changelog_test_payload());
    $this->releaseCommit = 'new-commit';
    $this->actingAs($this->admin)->postJson(route('admin.changelog.publish', $entry), ['revision' => 1])->assertUnprocessable()->assertJsonValidationErrors('version_mode');
    $this->putJson(route('admin.changelog.update', $entry), changelog_test_payload())->assertRedirect();
    $other = $service->save($this->admin, changelog_test_payload());
    $service->visibility($this->admin, $other, 1, true);
    $this->postJson(route('admin.changelog.publish', $entry), ['revision' => 2])->assertUnprocessable()->assertJsonValidationErrors('version_mode');
    expect($entry->fresh()->is_published)->toBeFalse();
});

it('keeps published version boundaries immutable through edits, unpublishing and republishing', function () {
    $service = app(ChangelogService::class);
    $first = $service->save($this->admin, changelog_test_payload());
    $service->visibility($this->admin, $first, 1, true);
    $this->releaseVersion = '1.6.9';
    $entry = $service->save($this->admin, changelog_test_payload('since_last'));
    $service->visibility($this->admin, $entry, 1, true);
    $publishedAt = $entry->fresh()->published_at->toIso8601String();
    $this->getJson(route('changelog.latest'))->assertJsonPath('entry.title', 'A better FullParty');
    $this->releaseVersion = '1.7.0';
    $data = changelog_test_payload();
    $data['revision'] = 2;
    $data['translations']['en']['title'] = 'Corrected wording';
    $this->actingAs($this->admin)->putJson(route('admin.changelog.update', $entry), $data)->assertRedirect();
    $this->getJson(route('changelog.latest'))->assertJsonPath('entry.title', 'Corrected wording');
    $this->postJson(route('admin.changelog.unpublish', $entry), ['revision' => 3])->assertRedirect();
    $this->getJson(route('changelog.show', $entry))->assertNotFound();
    $this->postJson(route('admin.changelog.publish', $entry), ['revision' => 4])->assertRedirect();
    $entry->refresh();
    expect($entry->version_from)->toBe('1.6.4')->and($entry->version_to)->toBe('1.6.9')->and($entry->published_at->toIso8601String())->toBe($publishedAt);
});

it('rejects stale edits and stale publication requests without overwriting another administrator', function () {
    $entry = app(ChangelogService::class)->save($this->admin, changelog_test_payload());
    $this->actingAs($this->admin)->putJson(route('admin.changelog.update', $entry), changelog_test_payload())->assertRedirect();
    $this->putJson(route('admin.changelog.update', $entry), changelog_test_payload())->assertUnprocessable()->assertJsonValidationErrors('revision');
    $this->postJson(route('admin.changelog.publish', $entry), ['revision' => 1])->assertUnprocessable()->assertJsonValidationErrors('revision');
    expect($entry->fresh()->revision)->toBe(2)->and($entry->fresh()->is_published)->toBeFalse();
});

it('rolls back publication if its audit event fails', function () {
    $entry = app(ChangelogService::class)->save($this->admin, changelog_test_payload());
    $revision = DB::table('changelog_publication_state')->value('revision');
    $this->mock(AuditLogger::class)->shouldReceive('log')->andThrow(new RuntimeException('Audit unavailable'));
    expect(fn () => app(ChangelogService::class)->visibility($this->admin, $entry, 1, true))->toThrow(RuntimeException::class);
    expect($entry->fresh()->is_published)->toBeFalse()->and(DB::table('changelog_publication_state')->value('revision'))->toBe($revision);
});
