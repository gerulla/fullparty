<?php

namespace App\Services\Auth;

use App\DTOs\QuotaCheck;
use App\DTOs\VerifiedSocialIdentity;
use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\Character;
use App\Models\GuestAccount;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Quotas\QuotaService;
use App\Support\Quotas\QuotaKey;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GuestAccountClaimService
{
    public function __construct(private readonly QuotaService $quotas) {}

    public function register(GuestAccount $guest, array $attributes, ?VerifiedSocialIdentity $identity = null): User
    {
        try {
            return DB::transaction(function () use ($guest, $attributes, $identity) {
                if (! GuestAccount::whereKey($guest->id)->whereNull('ended_at')->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['claim' => __('errors.guest_session_expired')]);
                }
                $email = $attributes['email'];
                if (User::whereRaw('LOWER(email) = ?', [$email])->exists()
                    || SocialAccount::whereRaw('LOWER(provider_email) = ?', [$email])->exists()
                    || ($identity && SocialAccount::where('provider', $identity->provider)->where('provider_user_id', $identity->providerUserId)->exists())) {
                    throw ValidationException::withMessages(['claim' => __('errors.guest_identity_taken')]);
                }
                if (User::whereRaw('LOWER(name) = ?', [mb_strtolower($attributes['name'])])->exists()) {
                    if (! $identity) {
                        throw ValidationException::withMessages(['username' => __('errors.guest_identity_taken')]);
                    }
                    // Provider display names are not unique. Keep the guest handle when one is already in use.
                    $attributes['name'] = $guest->name;
                }
                $user = User::forceCreate($attributes);
                if ($identity) {
                    $user->socialAccounts()->create([
                        ...$identity->attributes, 'provider' => $identity->provider, 'provider_user_id' => $identity->providerUserId,
                    ]);
                }

                // Freeze the selections as well as their characters while any private-link edits finish.
                $characterIds = $guest->applications()->orderBy('id')->lockForUpdate()
                    ->get(['id', 'selected_character_id'])->pluck('selected_character_id')->filter()->unique()->values();
                $characters = Character::whereKey($characterIds)->orderBy('id')->lockForUpdate()->get();
                if ($characters->contains(fn (Character $character) => $character->user_id !== null || $character->verified_at || $character->claimed_at)) {
                    throw ValidationException::withMessages(['claim' => __('errors.guest_character_now_linked')]);
                }

                if ($characters->isNotEmpty()) {
                    $this->quotas->assert(new QuotaCheck(QuotaKey::CHARACTERS_TOTAL, $user, amount: $characters->count()));
                }
                $active = $guest->applications()->whereIn('status', ActivityApplication::ACTIVE_STATUSES)
                    ->whereHas('activity', fn ($query) => $query->whereNotIn('status', Activity::ARCHIVED_STATUSES)
                        ->where(fn ($dates) => $dates->whereNull('starts_at')->orWhere('starts_at', '>=', now())))->count();
                if ($active > 0) {
                    $this->quotas->assert(new QuotaCheck(QuotaKey::ACTIVE_APPLICATIONS, $user, amount: $active));
                }

                foreach ($characters as $character) {
                    $character->update(['user_id' => $user->id, 'add_method' => 'manual', 'is_primary' => false, 'token' => null, 'expires_at' => null]);
                }
                $guest->applications()->update(['user_id' => $user->id, 'guest_account_id' => null, 'guest_access_token' => null]);
                $guest->forceFill(['ended_at' => now()])->save();

                return $user;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['claim' => __('errors.guest_identity_taken')]);
        }
    }
}
