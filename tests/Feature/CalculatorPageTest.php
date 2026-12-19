<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('requires a website admin to access the calculator shell and catalog', function () {
    $this->get(route('calculator.index'))
        ->assertRedirect(route('login'));

    $this->get(route('calculator.catalog'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $this->get(route('calculator.index'))->assertForbidden();
    $this->get(route('calculator.catalog'))
        ->assertForbidden();

    $mainSiteRoute = fn (string $name): string => rtrim((string) config('app.url'), '/').route($name, absolute: false);
    $user = User::factory()->admin()->create([
        'name' => 'Calculator Admin',
    ]);

    $this->actingAs($user)
        ->get(route('calculator.index'))
        ->assertOk()
        ->assertViewIs('calculator')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('auth.user.id', $user->id)
            ->where('auth.user.name', 'Calculator Admin')
            ->where('calculator.routes.dashboard', $mainSiteRoute('dashboard'))
            ->where('calculator.routes.settings', $mainSiteRoute('settings'))
            ->where('calculator.routes.logout', $mainSiteRoute('logout'))
            ->has('calculator.csrf_token'));
});
