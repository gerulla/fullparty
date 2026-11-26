<?php

namespace App\Services\Groups;

use App\Models\Character;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class GuestActivityCharacterService
{
    public function protectedCharacters(): Builder
    {
        return Character::query()->where(fn (Builder $query) => $query
            ->whereNotNull('user_id')->orWhereNotNull('verified_at')->orWhereNotNull('claimed_at'));
    }

    public function ensureEligible(array $applicant): void
    {
        if ($this->protectedCharacters()->where('lodestone_id', $applicant['lodestone_id'])->exists()) {
            $this->rejectOwnedCharacter();
        }
    }

    /** Resolve inside the caller's transaction, without changing account ownership. */
    public function resolve(array $applicant): Character
    {
        Character::query()->firstOrCreate(['lodestone_id' => $applicant['lodestone_id']], [
            'user_id' => null,
            'is_primary' => false,
            'name' => $applicant['name'],
            'world' => $applicant['world'],
            'datacenter' => $applicant['datacenter'],
            'avatar_url' => $applicant['avatar_url'] ?? null,
            'add_method' => 'guest_application',
        ]);

        $character = Character::query()->where('lodestone_id', $applicant['lodestone_id'])->lockForUpdate()->firstOrFail();
        if ($character->user_id !== null || $character->verified_at !== null || $character->claimed_at !== null) {
            $this->rejectOwnedCharacter();
        }

        $character->fill([
            'name' => $applicant['name'],
            'world' => $applicant['world'],
            'datacenter' => $applicant['datacenter'],
            'avatar_url' => $applicant['avatar_url'] ?? null,
        ]);
        if ($character->isDirty()) {
            $character->save();
        }

        return $character;
    }

    private function rejectOwnedCharacter(): never
    {
        throw ValidationException::withMessages([
            'guest_applicant.lodestone_id' => __('errors.guest_character_linked'),
        ]);
    }
}
