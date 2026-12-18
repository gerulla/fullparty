<?php

namespace App\Services\Groups;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class RosterDiscordLinks
{
    /** @return Collection<int, string> Discord IDs keyed by FullParty account. */
    public function forUsers(Builder|Collection $userIds): Collection
    {
        return User::query()->whereIn('id', $userIds)->with([
            'discordUserIntegration:id,user_id,discord_user_id',
            'socialAccounts' => fn ($query) => $query->where('provider', 'discord')->select(['id', 'user_id', 'provider_user_id']),
        ])->get(['id'])->mapWithKeys(function (User $user): array {
            $id = $user->discordUserIntegration?->discord_user_id
                ?: $user->socialAccounts->first()?->provider_user_id;

            return [$user->id => $id ? (string) $id : null];
        })->filter(fn ($id) => is_string($id) && preg_match('/^[0-9]{1,32}$/D', $id));
    }
}
