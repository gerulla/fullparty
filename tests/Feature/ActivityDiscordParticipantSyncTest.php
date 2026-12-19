<?php

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Character;
use App\Models\DiscordGuildIntegration;
use App\Models\DiscordUserIntegration;
use App\Models\Group;
use App\Models\IntegrationClient;
use App\Models\User;
use App\Services\Groups\ActivitySlotStateTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->freezeTime();
    Http::preventStrayRequests();
    $this->botResponse = ['success' => true];
    $this->botStatus = 200;
    Http::fake(['integration.fullparty.test/*' => fn () => Http::response($this->botResponse, $this->botStatus)]);
    $this->group = Group::factory()->open()->create();
    $this->activity = Activity::factory()->create([
        'group_id' => $this->group->id,
        'status' => Activity::STATUS_ASSIGNED,
        'starts_at' => now()->addHour(),
    ]);
    $this->character = Character::factory()->provisional()->create(['name' => 'Character Name', 'world' => 'Twintania']);
    $this->slot = $this->activity->slots()->firstOrFail();
    $this->slot->update(['assigned_character_id' => $this->character->id]);
    $this->guild = DiscordGuildIntegration::create([
        'group_id' => $this->group->id, 'discord_guild_id' => '123456789012345678', 'guild_installed_at' => now(),
    ]);
    $this->client = IntegrationClient::factory()->create();
    $this->url = route('groups.dashboard.activities.discord-participants.store', [
        'group' => $this->group, 'activity' => $this->activity, 'slot' => $this->slot,
    ]);
    $this->input = [
        'discord_user_id' => '234567890123456789',
        'expected_slot_state_token' => app(ActivitySlotStateTokenService::class)->generate($this->slot),
    ];
});

it('sends the signed event at the one-hour boundary without saving the temporary ID', function () {
    $character = $this->character->fresh()->getRawOriginal();
    $slot = $this->slot->fresh()->getRawOriginal();
    $this->actingAs($this->group->owner)->postJson($this->url, $this->input)
        ->assertOk()->assertExactJson(['success' => true]);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        $signature = 'sha256='.hash_hmac('sha256', $request->header('X-FullParty-Timestamp')[0].'.'.$request->body(), $this->client->webhook_signing_secret);

        return $request['event'] === IntegrationClient::EVENT_DISCORD_GUILD_RUN_PARTICIPANT_SYNC
            && $request['data'] === [
                'discord_guild_id' => '123456789012345678',
                'discord_user_id' => '234567890123456789',
                'nickname' => 'Character Name [Twintania]',
                'run_id' => $this->activity->id,
            ]
            && $request->hasHeader('X-FullParty-Signature', $signature);
    });
    expect($this->character->fresh()->getRawOriginal())->toBe($character)
        ->and($this->slot->fresh()->getRawOriginal())->toBe($slot)
        ->and(DiscordUserIntegration::count())->toBe(0);
    $audit = AuditLog::where('action', 'group.activity.roster.discord_participant_synced')->sole();
    expect($audit->metadata['character_name'])->toBe('Character Name')
        ->and(json_encode($audit->toArray()))->not->toContain($this->input['discord_user_id']);
    $this->assertDatabaseCount('jobs', 0);
});

it('blocks sync before publishing, too early and after completion', function () {
    $this->actingAs($this->group->owner);
    $this->activity->update(['status' => Activity::STATUS_SCHEDULED]);
    $this->postJson($this->url, $this->input)->assertUnprocessable();
    $this->activity->update(['status' => Activity::STATUS_ASSIGNED, 'starts_at' => now()->addSeconds(3601)]);
    $this->postJson($this->url, $this->input)->assertUnprocessable();
    $this->activity->update(['status' => Activity::STATUS_COMPLETE, 'starts_at' => now()]);
    $this->postJson($this->url, $this->input)->assertUnprocessable();
    Http::assertNothingSent();
});

it('requires a linked, installed and active guild', function () {
    $this->actingAs($this->group->owner);
    $this->guild->update(['removed_at' => now()]);
    $this->postJson($this->url, $this->input)->assertUnprocessable();
    $this->guild->update(['removed_at' => null, 'guild_installed_at' => null]);
    $this->postJson($this->url, $this->input)->assertUnprocessable();
    $this->guild->update(['guild_installed_at' => now(), 'group_id' => null]);
    $this->postJson($this->url, $this->input)->assertUnprocessable();
    Http::assertNothingSent();
});

it('permits a newly promoted moderator to sync an ongoing run', function () {
    $this->activity->update(['status' => Activity::STATUS_ONGOING, 'starts_at' => now()->subHours(3)]);
    $user = User::factory()->create();
    $membership = $this->group->memberships()->create(['user_id' => $user->id, 'role' => 'member']);
    $this->actingAs($user)->postJson($this->url, $this->input)->assertForbidden();
    Http::assertNothingSent();
    $membership->update(['role' => 'moderator']);
    $this->postJson($this->url, $this->input)->assertOk();
    Http::assertSentCount(1);
});

it('rejects guests, nonmembers and mismatched route models', function () {
    $this->postJson($this->url, $this->input)->assertUnauthorized();
    $this->actingAs(User::factory()->create())->postJson($this->url, $this->input)->assertNotFound();
    $other = Group::factory()->open()->create(['owner_id' => $this->group->owner_id]);
    $this->actingAs($this->group->owner)->postJson(route('groups.dashboard.activities.discord-participants.store', [
        'group' => $other, 'activity' => $this->activity, 'slot' => $this->slot,
    ]), $this->input)->assertNotFound();
    $otherActivity = Activity::factory()->create(['group_id' => $this->group->id]);
    $this->postJson(route('groups.dashboard.activities.discord-participants.store', [
        'group' => $this->group, 'activity' => $this->activity, 'slot' => $otherActivity->slots()->firstOrFail(),
    ]), $this->input)->assertNotFound();
    Http::assertNothingSent();
});

it('does not send for an empty slot or a stale assignment', function () {
    $this->slot->update(['assigned_character_id' => Character::factory()->create()->id]);
    $this->actingAs($this->group->owner)->postJson($this->url, $this->input)->assertConflict();
    $this->slot->update(['assigned_character_id' => null]);
    $this->input['expected_slot_state_token'] = app(ActivitySlotStateTokenService::class)->generate($this->slot->fresh());
    $this->postJson($this->url, $this->input)->assertUnprocessable();
    Http::assertNothingSent();
});

it('validates Discord IDs as numeric strings without flashing the supplied ID', function () {
    $this->actingAs($this->group->owner);
    $this->postJson($this->url, ['discord_user_id' => 234567890123456789] + $this->input)
        ->assertUnprocessable()->assertJsonValidationErrors('discord_user_id');
    $this->postJson($this->url, ['discord_user_id' => '<@234567890123456789>'] + $this->input)
        ->assertUnprocessable()->assertJsonValidationErrors('discord_user_id');
    $this->post($this->url, [
        'discord_user_id' => $this->input['discord_user_id'],
    ])->assertRedirect()->assertSessionMissing('_old_input.discord_user_id');
    Http::assertNothingSent();
});

it('surfaces bot HTTP and application failures without retaining echoed IDs', function (int $status, array $response) {
    $this->botResponse = $response;
    $this->botStatus = $status;
    $this->actingAs($this->group->owner)->postJson($this->url, $this->input)
        ->assertUnprocessable()->assertJsonValidationErrors('discord_user_id')
        ->assertDontSee($this->input['discord_user_id']);
    expect(json_encode($this->client->fresh()->toArray()))->not->toContain($this->input['discord_user_id'])
        ->and(AuditLog::where('action', 'group.activity.roster.discord_participant_synced')->exists())->toBeFalse()
        ->and(DiscordUserIntegration::count())->toBe(0);
})->with([
    [500, ['error' => 'Failed for 234567890123456789']],
    [200, ['success' => false, 'error' => 'Role missing for 234567890123456789']],
]);

it('requires an active bot with participant sync permission', function () {
    $this->actingAs($this->group->owner);
    $this->client->update(['allowed_events' => [IntegrationClient::EVENT_DISCORD_GUILD_RUN_STARTING_SOON]]);
    $this->postJson($this->url, $this->input)->assertUnprocessable();
    $this->client->update(['status' => IntegrationClient::STATUS_PAUSED, 'allowed_events' => [IntegrationClient::EVENT_DISCORD_GUILD_RUN_PARTICIPANT_SYNC]]);
    $this->postJson($this->url, $this->input)->assertUnprocessable();
    Http::assertNothingSent();
});
