<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GuestAccount extends Model
{
    protected $fillable = ['name', 'token_hash'];

    protected $hidden = ['token_hash'];

    public function applications(): HasMany
    {
        return $this->hasMany(ActivityApplication::class)->whereNull('user_id');
    }

    /** Called inside the application or roster write transaction, before locking the character. */
    public static function forSubmission(string $tokenHash, Activity $activity): self
    {
        $guest = self::query()->firstOrCreate(['token_hash' => $tokenHash], fn () => ['name' => 'Guest-'.Str::random(8)]);
        $guest = self::query()->lockForUpdate()->findOrFail($guest->id);
        if ($guest->ended_at !== null) {
            throw ValidationException::withMessages(['claim' => __('errors.guest_session_expired')]);
        }
        if ($guest->applications()->where('activity_id', $activity->id)->where('status', '!=', ActivityApplication::STATUS_WITHDRAWN)->exists()) {
            throw ValidationException::withMessages(['guest_applicant' => __('errors.guest_already_registered')]);
        }

        return $guest;
    }
}
