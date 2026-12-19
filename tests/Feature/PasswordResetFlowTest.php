<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

it('only sends reset mail for known addresses without revealing account existence', function () {
    Notification::fake();

    $this->from(route('password.request'))
        ->post(route('password.email'), [
            'email' => 'missing@example.com',
        ])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('success', ['password_reset_link_sent']);

    Notification::assertNothingSent();

    $user = User::factory()->create([
        'email' => 'reset@example.com',
    ]);

    $this->from(route('password.request'))
        ->post(route('password.email'), [
            'email' => 'RESET@example.com',
        ])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('success', ['password_reset_link_sent']);

    Notification::assertSentTo($user, ResetPassword::class);
});

it('accepts a reset token once and revokes old sessions', function () {
    $user = User::factory()->create([
        'email' => 'reset@example.com',
        'password' => Hash::make('OldPassword123!'),
    ]);

    $token = Password::broker()->createToken($user);

    DB::table('sessions')->insert([
        'id' => 'old-session',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.2',
        'user_agent' => 'Other browser',
        'payload' => 'payload',
        'last_activity' => now()->subMinute()->timestamp,
    ]);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'RESET@example.com',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ])
        ->assertRedirect(route('login'))
        ->assertSessionHas('success', ['password_reset']);

    expect(Hash::check('NewPassword123!', $user->fresh()->password))->toBeTrue()
        ->and(Hash::check('OldPassword123!', $user->fresh()->password))->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'old-session')->exists())->toBeFalse();

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'ReplayPassword123!',
        'password_confirmation' => 'ReplayPassword123!',
    ])->assertSessionHasErrors(['email']);
    expect(Hash::check('NewPassword123!', $user->fresh()->password))->toBeTrue();
});
