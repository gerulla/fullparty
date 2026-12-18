<?php

use App\Http\Controllers\Api\XivPluginUserController;
use App\Models\Character;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Contracts\ApprovedDeviceAuthorizationResponse;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

it('uses xivplugin as the Passport device verification page', function () {
    expect(route('xivplugin.device', [], false))->toBe('/xivplugin');

    $this->get(route('xivplugin.device'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/XivPlugin/DeviceCode')
            ->where('prefilledUserCode', '')
        );
});

it('sends plugin user codes into Passport device authorization', function () {
    $this->get(route('xivplugin.device', ['user_code' => 'ABCD-EFGH']))
        ->assertRedirect(route('xivplugin.device.authorize', [
            'user_code' => 'ABCD-EFGH',
        ]));
});

it('redisplays an expired code with a field error so it can be corrected', function () {
    $this->actingAs(User::factory()->create());
    $client = app(ClientRepository::class)->createDeviceAuthorizationGrantClient('FullParty XIV Plugin', false);
    Passport::deviceCode()->forceFill([
        'id' => str_repeat('a', 80),
        'client_id' => $client->id,
        'user_code' => 'BCDFGHJK',
        'scopes' => ['xivplugin:read'],
        'revoked' => false,
        'expires_at' => now()->subMinute(),
    ])->save();

    $this->get(route('xivplugin.device.authorize', ['user_code' => 'BCDF-GHJK']))
        ->assertRedirect(route('xivplugin.device'));

    $this->get(route('xivplugin.device'))->assertInertia(fn (Assert $page) => $page
        ->component('auth/XivPlugin/DeviceCode')
        ->where('prefilledUserCode', 'BCDF-GHJK')
        ->where('errors.user_code', __('xivplugin.device.invalid_code')));
});

it('returns approved plugin connections to the confirmation screen', function () {
    $request = Request::create(route('xivplugin.device.authorize'), 'POST');
    $request->setLaravelSession(app('session.store'));

    $response = app(ApprovedDeviceAuthorizationResponse::class)->toResponse($request);

    expect($response->getTargetUrl())->toBe(route('xivplugin.device'));
    $this->get($response->getTargetUrl())->assertInertia(fn (Assert $page) => $page
        ->component('auth/XivPlugin/DeviceCode')
        ->where('status', 'authorization-approved'));
});

it('returns the authenticated plugin user summary', function () {
    $user = User::factory()->create();
    $character = Character::factory()->for($user)->create([
        'is_primary' => true,
        'name' => 'Giki Chomusuke',
        'world' => 'Lich',
        'datacenter' => 'Light',
    ]);

    $request = Request::create(route('api.xivplugin.me'), 'GET');
    $request->setUserResolver(fn () => $user);

    $payload = app(XivPluginUserController::class)->show($request)->getData(true);

    expect($payload['user']['id'])->toBe($user->id)
        ->and($payload['user']['primary_character']['id'])->toBe($character->id)
        ->and($payload['user']['primary_character']['name'])->toBe('Giki Chomusuke')
        ->and($payload['user']['primary_character']['world'])->toBe('Lich')
        ->and($payload['user']['primary_character']['datacenter'])->toBe('Light');
});
