<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('only allows administrators to access Pulse in production', function () {
    config()->set('app.env', 'production');

    $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/pulse')->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get('/pulse')->assertOk();
});
