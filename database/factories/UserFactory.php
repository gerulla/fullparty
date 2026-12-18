<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'avatar_url' => fake()->imageUrl(256, 256, 'people'),
            'platforms' => ['pc'],
            'is_admin' => false,
            'public_profile' => true,
            'public_characters' => true,
            'application_notifications' => true,
            'run_and_reminder_notifications' => true,
            'group_update_notifications' => true,
            'assignment_notifications' => true,
            'account_character_notifications' => true,
            'system_notice_notifications' => false,
            'email_notifications' => false,
            'discord_notifications' => false,
            'time_display_mode' => User::TIME_DISPLAY_LOCAL,
            'remember_token' => Str::random(10),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            if (! $user->hasVerifiedEmail() || $user->medas_tour_pending) {
                return;
            }

            $user->onboardingState()->create([
                'current_step' => 'next',
                'notification_preferences_completed_at' => now(),
                'completed_at' => now(),
            ]);
        });
    }

    public function pendingOnboarding(): static
    {
        return $this->withoutAfterCreating()->state(['platforms' => []]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_admin' => true,
        ]);
    }
}
