<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('enables group creation previews for verified local users', function () {
    app()->instance('env', 'local');

    $this->get(route('groups.create'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('groups.create'))->assertRedirect(route('verification.notice'));

    $this->actingAs(User::factory()->create())
        ->get(route('groups.create', ['locale' => 'en']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('V2/Groups/Create')
            ->where('theme_preview_enabled', true));
});
