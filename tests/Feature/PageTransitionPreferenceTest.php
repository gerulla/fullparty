<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('saves independent transition and seasonal preferences for the authenticated account', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $settings = route('settings', ['section' => 'general']);

    $this->patchJson(route('settings.seasonal-theme'), ['seasonal_theme' => false])->assertUnauthorized();
    $this->patchJson(route('settings.page-transition'), ['page_transition_enabled' => false])->assertUnauthorized();
    $this->actingAs($user)->patchJson(route('settings.page-transition'), ['page_transition_enabled' => 'invalid'])
        ->assertJsonValidationErrors('page_transition_enabled');

    $this->from($settings)->patch(route('settings.page-transition'), [
        'page_transition_enabled' => false,
    ])->assertRedirect($settings);
    expect($user->fresh()->page_transition_enabled)->toBeFalse()
        ->and($otherUser->fresh()->page_transition_enabled)->toBeTrue();
    $this->get($settings)->assertOk()->assertSee('data-page-transitions="off"', false)
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.page_transition_enabled', false));

    $this->patchJson(route('settings.seasonal-theme'), ['seasonal_theme' => false, 'page_transition_enabled' => true])
        ->assertOk()->assertJsonPath('seasonal_theme', false);
    $user->refresh();
    expect($user->seasonal_theme)->toBeFalse()
        ->and($user->page_transition_enabled)->toBeFalse()
        ->and($otherUser->fresh()->seasonal_theme)->toBeTrue();
});
