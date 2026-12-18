<?php

namespace App\Services\Users;

use App\Models\User;
use App\Models\UserOnboardingState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UserOnboarding
{
    public function __construct(
        private readonly UserProfileCustomization $profile,
        private readonly UserSettingsChanges $changes,
    ) {}

    public function completeMedasSetup(User $owner): void
    {
        DB::transaction(function () use ($owner) {
            $user = User::lockForUpdate()->findOrFail($owner->id);
            if (! $user->medas_tour_pending) {
                return;
            }
            if (empty($user->platforms)) {
                throw ValidationException::withMessages(['platforms' => __('dashboard.onboarding_v2.platforms.hint')]);
            }

            // The rollout replaces any unfinished welcome flow for existing accounts.
            $state = $user->onboardingState()->firstOrNew();
            if (! $state->completed_at) {
                $state->fill(['current_step' => 'next', 'completed_at' => now()])->save();
            }
            $user->forceFill(['medas_tour_pending' => false])->save();
        });
    }

    public function move(User $owner, array $data): UserOnboardingState
    {
        return DB::transaction(function () use ($owner, $data) {
            $user = User::lockForUpdate()->findOrFail($owner->id);
            $state = $user->onboardingState()->firstOrCreate([], ['current_step' => 'welcome']);
            $from = $data['from_step'];
            $next = $data['current_step'];

            if ($state->completed_at || $state->current_step === $next) {
                return $state;
            }
            $steps = UserOnboardingState::STEPS;
            if ($state->current_step !== $from || abs(array_search($from, $steps, true) - array_search($next, $steps, true)) !== 1) {
                throw ValidationException::withMessages(['current_step' => __('dashboard.onboarding_v2.stale')]);
            }

            if ($from === 'profile' && $next === 'platforms') {
                if (isset($data['name'])) {
                    $this->profile->rename($user, $data['name']);
                }
                if (isset($data['profile_picture']) || isset($data['background_image'])) {
                    $this->profile->save($user, $data['profile_picture'] ?? null, cover: $data['background_image'] ?? null);
                }
            }
            if ($from === 'platforms' && $next === 'email') {
                $user->update(['platforms' => $data['platforms']]);
            }
            if ($from === 'email' && $next === 'next') {
                $previous = $user->email_notifications;
                $enabled = (bool) $data['email_notifications'];
                $user->update(['email_notifications' => $enabled]);
                $state->notification_preferences_completed_at ??= now();
                if ($previous !== $enabled) {
                    $this->changes->notifications($user, ['email_notifications' => ['old' => $previous, 'new' => $enabled]]);
                }
            }

            $state->current_step = $next;
            $state->save();

            return $state;
        });
    }

    public function complete(User $owner): UserOnboardingState
    {
        return DB::transaction(function () use ($owner) {
            $user = User::lockForUpdate()->findOrFail($owner->id);
            $state = $user->onboardingState()->firstOrCreate([], ['current_step' => 'welcome']);
            if ($state->completed_at) {
                return $state;
            }
            if ($state->current_step !== 'next' || empty($user->platforms) || ! $state->notification_preferences_completed_at) {
                throw ValidationException::withMessages(['current_step' => __('dashboard.onboarding_v2.stale')]);
            }
            $state->update(['completed_at' => now()]);

            return $state;
        });
    }
}
