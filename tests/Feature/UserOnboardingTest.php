<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('sends each account to just its required setup and releases it before the optional tour', function () {
    $existing = User::factory()->pendingOnboarding()->create(['medas_tour_pending' => true]);
    $existing->onboardingState()->create(['current_step' => 'profile']);
    $other = User::factory()->pendingOnboarding()->create(['medas_tour_pending' => true]);
    $new = User::factory()->pendingOnboarding()->create();
    $complete = route('onboarding.medas.complete');
    $document = ['Accept' => 'text/html'];

    $this->postJson($complete)->assertUnauthorized();
    $this->actingAs($new)->get(route('settings'), $document)->assertRedirect(route('dashboard'));
    $this->postJson($complete)->assertNoContent();
    $this->get(route('dashboard'), $document)->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.medas_tour_pending', false)->where('onboarding.required', true));

    $this->actingAs($existing)->get(route('settings'), $document)->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'), $document)->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.medas_tour_pending', true)->where('onboarding.required', false));
    $this->getJson(route('changelog.latest'))->assertOk();
    $this->postJson($complete)->assertJsonValidationErrors('platforms');
    $this->put(route('settings.platforms'), ['platforms' => ['pc']])->assertSessionHasNoErrors();
    $this->postJson($complete)->assertNoContent();
    $this->postJson($complete)->assertNoContent();
    $this->actingAs($existing->fresh())->get(route('settings'), $document)->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.medas_tour_pending', false)->where('onboarding.required', false));
    expect($other->fresh()->medas_tour_pending)->toBeTrue();
});

it('finishes onboarding with multiple platforms and an explicit email choice', function (bool $optIn) {
    $user = User::factory()->pendingOnboarding()->create(['name' => 'Original name', 'email_notifications' => false]);
    $this->actingAs($user);
    $move = fn (string $from, string $to, array $fields = []) => $this->patchJson(route('onboarding.update'), [
        'from_step' => $from, 'current_step' => $to, ...$fields,
    ]);

    $move('welcome', 'next')->assertUnprocessable();
    $this->postJson(route('onboarding.complete'))->assertUnprocessable();
    $move('welcome', 'profile')->assertOk();
    $move('profile', 'platforms')->assertOk();
    $move('platforms', 'email', ['platforms' => ['invalid']])->assertJsonValidationErrors('platforms.0');
    $platforms = ['pc', 'mac', 'ps5', 'steam', 'xbox', 'switch'];
    $move('platforms', 'email', ['platforms' => $platforms])->assertOk();
    $move('email', 'next')->assertJsonValidationErrors('email_notifications');
    $move('email', 'next', ['email_notifications' => $optIn])->assertOk();
    $this->postJson(route('onboarding.complete'))->assertOk()->assertJsonPath('onboarding.required', false);
    $this->postJson(route('onboarding.complete'))->assertOk();

    $user->refresh();
    expect($user->platforms)->toBe($platforms)
        ->and($user->name)->toBe('Original name')
        ->and($user->email_notifications)->toBe($optIn)
        ->and($user->notification_preferences_reviewed_at)->toBeNull();

    $this->put(route('settings.platforms'), ['platforms' => ['xbox', 'switch']])->assertRedirect()->assertSessionHasNoErrors();
    expect($user->fresh()->platforms)->toBe(['xbox', 'switch']);
})->with([false, true]);

it('saves the optional account name, photo and cover together and preserves the rest of the profile', function () {
    Storage::fake('public');
    $user = User::factory()->pendingOnboarding()->create();
    $user->homeProfile()->create(['description' => 'My existing bio']);
    $user->onboardingState()->create(['current_step' => 'profile']);
    $this->actingAs($user)->post(route('onboarding.update'), [
        '_method' => 'PATCH',
        'from_step' => 'profile',
        'current_step' => 'platforms',
        'name' => 'Raid friend',
        'profile_picture' => UploadedFile::fake()->image('portrait.jpg'),
        'background_image' => UploadedFile::fake()->image('cover.jpg'),
    ])->assertOk()->assertJsonPath('onboarding.current_step', 'platforms');

    $user->refresh();
    expect($user->name)->toBe('Raid friend')
        ->and($user->avatar_url)->not->toBeEmpty()
        ->and($user->homeProfile->background_image_url)->not->toBeEmpty()
        ->and($user->homeProfile->description)->toBe('My existing bio');
});
