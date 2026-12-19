<?php

use App\DTOs\LodestoneCharacterData;
use App\DTOs\LodestoneCharacterSearchResult;
use App\Exceptions\LodestoneFetchException;
use App\Models\ActivityApplication;
use App\Models\Character;
use App\Models\User;
use App\Services\Characters\CharacterProfileRefreshService;
use App\Services\Lodestone\LodestoneCharacterSearchService;
use App\Services\Lodestone\LodestoneHttpClient;
use App\Services\Lodestone\LodestoneScraper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->instance('env', 'production');
    Queue::fake();
    Http::preventStrayRequests();
    Cache::flush();
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->withSession(['_token' => 'onboarding-test-csrf'])->withHeader('X-CSRF-TOKEN', 'onboarding-test-csrf');
});

function onboardingProfile(): LodestoneCharacterData
{
    return new LodestoneCharacterData(
        lodestoneId: '12345678', profileUrl: 'https://na.finalfantasyxiv.com/lodestone/character/12345678/',
        classJobUrl: 'https://na.finalfantasyxiv.com/lodestone/character/12345678/class_job/',
        name: 'Test Adventurer', world: 'Lich', dataCenter: 'Light', avatarUrl: 'https://example.test/avatar.png', bio: '', extraData: [],
    );
}

function onboardingXivCharacter(array $overrides = []): array
{
    return array_replace([
        'lodestone_id' => '12345678', 'name' => 'Test Adventurer', 'home_world' => 'Lich',
        'data_center' => 'Light', 'avatar_url' => null, 'verified_at' => '2026-01-01T00:00:00Z',
    ], $overrides);
}

function linkOnboardingXivAuth(User $user): void
{
    $user->socialAccounts()->create([
        'provider' => 'xivauth', 'provider_user_id' => 'xiv-test-user',
        'access_token' => 'test-token', 'expires_at' => now()->addHour(),
    ]);
}

it('filters linked characters per account without changing the shared cached search results', function () {
    $other = User::factory()->create();
    $character = Character::factory()->for($this->user)->unverified()->create(['lodestone_id' => '12345678']);
    $this->mock(LodestoneHttpClient::class)->shouldReceive('fetch')->once()->andReturn(<<<'HTML'
        <html><body>
            <a class="entry__link" href="/lodestone/character/12345678/">
                <p class="entry__name">Test Adventurer</p>
                <p class="entry__world">Lich [Light]</p>
            </a>
        </body></html>
        HTML);
    $url = route('characters.onboarding.search', ['name' => 'Test Adventurer', 'world' => 'Lich']);

    $this->getJson($url)->assertOk()->assertExactJson(['characters' => []]);
    $this->actingAs($other)->getJson($url)->assertOk()->assertJsonCount(1, 'characters')
        ->assertJsonPath('characters.0.lodestone_id', '12345678');

    $character->update(['user_id' => null]);
    $this->actingAs($this->user)->getJson($url)->assertOk()->assertJsonCount(1, 'characters')
        ->assertJsonPath('characters.0.lodestone_id', '12345678');
    Http::assertNothingSent();
});

it('applies the search result limit after removing linked characters and preserves result order', function () {
    $results = collect(range(1, 25))->map(fn (int $index) => new LodestoneCharacterSearchResult(
        (string) (12345600 + $index), 'Test Adventurer', 'Lich', 'Light', null, 'https://example.test/profile',
    ));
    Character::factory()->for($this->user)->unverified()->create(['lodestone_id' => '12345601']);
    Character::factory()->for($this->user)->create(['lodestone_id' => '12345602', 'verified_at' => now()]);
    Character::factory()->for($this->user)->create(['lodestone_id' => '12345603', 'claimed_at' => now()]);
    $this->mock(LodestoneCharacterSearchService::class, function ($mock) use ($results) {
        $mock->shouldReceive('availableWorlds')->andReturn(['Lich']);
        $mock->shouldReceive('search')->once()->with('Test Adventurer', '', PHP_INT_MAX)->andReturn($results->all());
    });
    $response = $this->getJson(route('characters.onboarding.search', ['name' => 'Test Adventurer']))
        ->assertOk()->assertJsonCount(20, 'characters');
    expect(array_column($response->json('characters'), 'lodestone_id'))
        ->toBe(array_map(fn (int $index) => (string) (12345600 + $index), range(4, 23)));
    Http::assertNothingSent();
});

it('adds an unverified character once and preserves its later claim on repeat searches', function () {
    $this->mock(LodestoneScraper::class)->shouldReceive('scrapeProfile')->once()->with('12345678')->andReturn(onboardingProfile());
    $payload = ['method' => 'lodestone', 'lodestone_id' => '12345678', 'name' => 'Forged', 'claimed_at' => now()->toIso8601String()];
    $first = $this->postJson(route('characters.onboarding.store'), $payload)->assertOk()
        ->assertJsonPath('character.name', 'Test Adventurer')->assertJsonPath('character.status', 'unverified');
    $this->postJson(route('characters.onboarding.store'), $payload)->assertOk()
        ->assertJsonPath('character.id', $first->json('character.id'));
    expect(Character::count())->toBe(1);
    $character = Character::sole();
    expect($character->user_id)->toBe($this->user->id)
        ->and($character->verified_at)->toBeNull()->and($character->claimed_at)->toBeNull()
        ->and($character->token)->toBeNull()->and((bool) $character->is_primary)->toBeFalse();
    $this->assertDatabaseCount('notification_events', 1);
    $this->assertDatabaseHas('audit_logs', ['action' => 'character.added', 'scope_id' => $character->id]);

    $character->update(['claimed_at' => now(), 'is_primary' => true]);
    $this->postJson(route('characters.onboarding.store'), $payload)->assertOk()->assertJsonPath('character.status', 'claimed');
    expect($character->fresh()->isClaimed())->toBeTrue()->and((bool) $character->fresh()->is_primary)->toBeTrue();
});

it('does not claim guest applications or verify a provisional character through search', function () {
    $character = Character::factory()->provisional()->create(['lodestone_id' => '12345678']);
    $application = ActivityApplication::factory()->guest()->create([
        'selected_character_id' => $character->id, 'applicant_lodestone_id' => '12345678',
    ]);
    $this->mock(LodestoneScraper::class)->shouldReceive('scrapeProfile')->once()->andReturn(onboardingProfile());
    $this->postJson(route('characters.onboarding.store'), ['method' => 'lodestone', 'lodestone_id' => '12345678'])
        ->assertOk()->assertJsonPath('character.id', $character->id)->assertJsonPath('character.status', 'unverified');
    expect($application->fresh()->user_id)->toBeNull()
        ->and($character->fresh()->verified_at)->toBeNull();
});

it('enforces character quotas and never creates an extra character', function () {
    config(['quotas.mode' => 'enforce', 'quotas.limits' => array_replace(config('quotas.limits'), ['characters.total' => 1])]);
    Character::factory()->for($this->user)->create();
    $this->mock(LodestoneScraper::class)->shouldReceive('scrapeProfile')->once()->andReturn(onboardingProfile());
    $this->postJson(route('characters.onboarding.store'), ['method' => 'lodestone', 'lodestone_id' => '12345678'])
        ->assertUnprocessable()->assertJsonValidationErrors('quota');
    expect(Character::count())->toBe(1);
});

it('only lists and imports verified XIVAuth characters and ignores forged metadata', function () {
    linkOnboardingXivAuth($this->user);
    Http::fake(['xivauth.net/api/v1/characters' => Http::response([
        onboardingXivCharacter(['verification_key' => 'secret', 'persistent_key' => 'private']),
        onboardingXivCharacter(['lodestone_id' => '87654321', 'verified_at' => null]),
    ])]);
    $this->getJson(route('characters.onboarding.xivauth'))->assertOk()->assertJsonCount(1, 'characters')
        ->assertJsonPath('characters.0.lodestone_id', '12345678')
        ->assertJsonMissingPath('characters.0.verification_key')->assertJsonMissingPath('characters.0.persistent_key');

    $this->postJson(route('characters.onboarding.store'), ['method' => 'xivauth', 'lodestone_id' => '87654321'])
        ->assertUnprocessable()->assertJsonPath('errors.onboarding.0', 'xivauth_character_unavailable');
    expect(Character::count())->toBe(0);

    $this->postJson(route('characters.onboarding.store'), [
        'method' => 'xivauth', 'lodestone_id' => '12345678', 'name' => 'Forged', 'world' => 'Phoenix',
    ])->assertOk()->assertJsonPath('character.name', 'Test Adventurer')->assertJsonPath('character.status', 'claimed');
    expect(Character::sole()->claimed_at)->not->toBeNull();
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token'));
});

it('handles provider outages without exposing provider details', function () {
    linkOnboardingXivAuth($this->user);
    Http::fake(['xivauth.net/api/v1/characters' => Http::response(['error' => 'provider detail'], 503)]);
    $this->getJson(route('characters.onboarding.xivauth'))->assertUnprocessable()
        ->assertJsonPath('errors.onboarding.0', 'xivauth_unavailable');
});

it('preserves added characters when refresh fails and supports retry', function () {
    $character = Character::factory()->for($this->user)->unverified()->create();
    $this->mock(CharacterProfileRefreshService::class)->shouldReceive('refresh')->once()->andThrow(LodestoneFetchException::timeout('mock'));
    $this->postJson(route('characters.onboarding.refresh', $character))->assertUnprocessable()
        ->assertJsonPath('errors.onboarding.0', 'lodestone_unavailable');
    expect($character->fresh()->user_id)->toBe($this->user->id);
    $this->mock(CharacterProfileRefreshService::class)->shouldReceive('refresh')->once()->andReturn(['fflogs_error' => null]);
    $this->postJson(route('characters.onboarding.refresh', $character))->assertOk()->assertJsonPath('partial', false);
    expect(Character::count())->toBe(1);
});

it('restricts refresh and the claim placeholder to the character owner', function () {
    $other = Character::factory()->create();
    $this->postJson(route('characters.onboarding.refresh', $other))->assertNotFound();
    $this->get(route('characters.claim', $other))->assertNotFound();
    $owned = Character::factory()->for($this->user)->unverified()->create();
    $this->get(route('characters.claim', $owned))->assertOk()->assertInertia(fn (Assert $page) => $page->component('V2/Characters/Claim'));
});

it('requires sign-in to search and add characters', function () {
    auth()->logout();
    $this->getJson(route('characters.onboarding.search', ['name' => 'Tester']))->assertUnauthorized();
    $this->postJson(route('characters.onboarding.store'), ['method' => 'lodestone', 'lodestone_id' => '12345678'])->assertUnauthorized();
});

it('returns to the xiv picker after linking without importing any characters yet', function () {
    $providerUser = (new SocialiteUser)->map(['id' => 'new-xiv', 'name' => 'Test', 'email' => $this->user->email])
        ->setRaw(['email_verified' => true, 'characters' => [onboardingXivCharacter()]])->setToken('test-token');
    $driver = Mockery::mock();
    $driver->shouldReceive('enablePKCE', 'withEmailScope', 'withCharactersScope')->andReturnSelf();
    $driver->shouldReceive('redirect')->once()->andReturnUsing(function () {
        session()->put('state', 'generated-state');

        return redirect('https://xivauth.net/oauth/authorize');
    });
    $driver->shouldReceive('user')->once()->andReturn($providerUser);
    Socialite::shouldReceive('driver')->with('xivauth')->twice()->andReturn($driver);
    $this->get(route('xivauth.redirect', ['onboarding' => 1, 'return_url' => 'https://untrusted.example']))
        ->assertRedirect('https://xivauth.net/oauth/authorize')
        ->assertSessionHas('character_onboarding.oauth.user_id', $this->user->id)
        ->assertSessionHas('character_onboarding.oauth.state', 'generated-state')
        ->assertSessionMissing('character_onboarding.oauth.return_url');
    $this->get(route('xivauth.callback', ['state' => 'generated-state']))
        ->assertRedirect(route('characters.create', ['locale' => 'en', 'import' => 'xivauth']))
        ->assertSessionMissing('character_onboarding.oauth');
    $this->assertDatabaseHas('social_accounts', ['user_id' => $this->user->id, 'provider' => 'xivauth']);
    expect(Character::count())->toBe(0);
});

it('rejects onboarding callbacks with a changed session account or state', function (string $mismatch) {
    Socialite::shouldReceive('driver')->never();
    $this->withSession(['character_onboarding.oauth' => [
        'user_id' => $mismatch === 'user' ? $this->user->id + 1 : $this->user->id,
        'state' => 'oauth-state', 'locale' => 'en',
    ]])->get(route('xivauth.callback', ['state' => $mismatch === 'state' ? 'wrong' : 'oauth-state']))
        ->assertSessionHasErrors('error');
    $this->assertDatabaseCount('social_accounts', 0);
})->with(['user', 'state']);

it('handles oauth cancellation without linking or importing', function () {
    Socialite::shouldReceive('driver')->never();
    $this->withSession(['character_onboarding.oauth' => [
        'user_id' => $this->user->id, 'state' => 'oauth-state', 'locale' => 'en',
    ]])->get(route('xivauth.callback', ['state' => 'oauth-state', 'error' => 'access_denied']))
        ->assertRedirect(route('characters.create', ['locale' => 'en', 'import' => 'xivauth']))
        ->assertSessionHasErrors('onboarding');
    $this->assertDatabaseCount('social_accounts', 0);
    expect(Character::count())->toBe(0);
});

it('keeps csrf protection on the new mutations', function () {
    $this->withHeader('X-CSRF-TOKEN', 'wrong-token')
        ->postJson(route('characters.onboarding.store'), ['method' => 'lodestone', 'lodestone_id' => '12345678'])
        ->assertStatus(419);
    expect(Character::count())->toBe(0);
});

it('refreshes expired xiv credentials before fetching the verified character list', function () {
    linkOnboardingXivAuth($this->user);
    $account = $this->user->socialAccounts()->sole();
    $account->update(['expires_at' => now()->subMinute(), 'refresh_token' => 'old-refresh']);
    Http::fake([
        'xivauth.net/oauth/token' => Http::response(['access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'expires_in' => 3600]),
        'xivauth.net/api/v1/characters' => Http::response([onboardingXivCharacter()]),
    ]);
    $this->getJson(route('characters.onboarding.xivauth'))->assertOk()->assertJsonCount(1, 'characters');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/characters') && $request->hasHeader('Authorization', 'Bearer new-access'));
    expect($account->fresh()->refresh_token)->toBe('new-refresh');
});

it('offers reconnection when the xiv refresh token is rejected without exposing the response', function () {
    linkOnboardingXivAuth($this->user);
    $this->user->socialAccounts()->sole()->update(['expires_at' => now()->subMinute(), 'refresh_token' => 'old-refresh']);
    Http::fake(['xivauth.net/oauth/token' => Http::response(['error' => 'invalid_grant', 'detail' => 'private provider info'], 400)]);
    $this->getJson(route('characters.onboarding.xivauth'))->assertUnprocessable()
        ->assertJsonPath('errors.onboarding.0', 'xivauth_reconnect')->assertDontSee('private provider info');
    Http::assertSentCount(1);
});
