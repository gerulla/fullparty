<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

it('remembers the first localized page in the session and a persistent cookie', function () {
    $this->getJson('/ja/changelog/latest')->assertOk()
        ->assertSessionMissing('locale')->assertCookieMissing('locale');

    $response = $this->get('/de/auth/login')
        ->assertSee('<html lang="de"', false)
        ->assertOk()
        ->assertSessionHas('locale', 'de')
        ->assertCookie('locale', 'de');

    expect($response->getCookie('locale')->getExpiresTime())->toBeGreaterThan(now()->addYear()->timestamp);

    $this->get('/en/auth/login?next=home')
        ->assertRedirect('/de/auth/login?next=home')
        ->assertSessionHas('locale', 'de')
        ->assertCookie('locale', 'de');
});

it('restores the locale cookie and honors explicit changes', function () {
    $this->withCookie('locale', 'en')->get('/de/auth/login')
        ->assertRedirect('/en/auth/login')
        ->assertSessionHas('locale', 'en')
        ->assertCookie('locale', 'en');

    $this->postJson('/en/locale', ['locale' => 'de'])
        ->assertNoContent()->assertSessionHas('locale', 'de')->assertCookie('locale', 'de');
    $this->get('/en/auth/login')->assertRedirect('/de/auth/login');
});

it('verifies an absolute signed email link without rewriting its locale', function () {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), [
        'id' => $user->id, 'hash' => sha1($user->email), 'locale' => 'de',
    ]);

    $this->actingAs($user)->withSession(['locale' => 'en']);
    $this->followingRedirects()->get($url.'&extra=changed')->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();

    $this->get($url)
        ->assertRedirect(route('dashboard', ['locale' => 'en']))
        ->assertSessionHas('locale', 'en')
        ->assertCookie('locale', 'en');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects expired signed email links when the preferred locale differs', function () {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
        'id' => $user->id, 'hash' => sha1($user->email), 'locale' => 'de',
    ]);

    $this->actingAs($user)->withSession(['locale' => 'en'])->followingRedirects()->get($url)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('preserves relative signed URLs as well as absolute ones', function () {
    Route::middleware(['web', 'signed:relative'])->get('/{locale}/test-signed-link', fn () => response('Valid signed link'))
        ->whereIn('locale', ['en', 'de', 'fr', 'ja'])->name('test.signed-link');
    Route::getRoutes()->refreshNameLookups();
    $url = URL::temporarySignedRoute('test.signed-link', now()->addMinutes(5), ['locale' => 'de'], absolute: false);

    $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertSee('Valid signed link')
        ->assertSessionHas('locale', 'en');
});
