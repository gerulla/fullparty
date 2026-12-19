<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('requires a verified website administrator to open the admin panel', function () {
    $this->get(route('admin.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.index'))->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create(['is_admin' => true]))
        ->get(route('admin.index'))->assertRedirect(route('verification.notice'));

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('admin.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Index')
            ->where('auth.user.is_admin', true));
});
