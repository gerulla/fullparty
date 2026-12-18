<?php

namespace App\Services\Users;

use App\Models\User;
use App\Services\ManagedImageStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class UserProfileCustomization
{
    public function __construct(
        private readonly ManagedImageStorage $images,
        private readonly UserSettingsChanges $changes,
    ) {}

    /** Settings calls this with only a picture. The profile editor submits all fields together. */
    public function save(User $owner, ?UploadedFile $picture, ?array $profile = null, ?UploadedFile $cover = null): ?string
    {
        return DB::transaction(function () use ($owner, $picture, $profile, $cover) {
            $newPicture = $this->images->uploadImageIfPresent($picture, 'users', shouldProcess: true);
            if ($newPicture !== null) {
                DB::afterRollBack(fn () => $this->images->deleteManagedImage($newPicture, 'users'));
            }
            $newCover = $this->images->uploadImageIfPresent($cover, 'home-profiles');
            if ($newCover !== null) {
                DB::afterRollBack(fn () => $this->images->deleteManagedImage($newCover, 'home-profiles'));
            }

            $user = User::query()->lockForUpdate()->findOrFail($owner->id);
            if ($profile !== null || $newCover !== null) {
                $home = $user->homeProfile()->firstOrNew();
                $oldCover = $home->background_image_url;
                $background = ($profile['reset_background_image'] ?? false) ? null : ($newCover ?? $oldCover);
                if ($profile !== null) {
                    $home->fill([
                        'display_character_class_id' => $profile['display_character_class_id'] ?? null,
                        'description' => $profile['description'] ?? null,
                    ]);
                }
                $home->background_image_url = $background;
                $home->save();
                if ($oldCover && $background !== $oldCover) {
                    DB::afterCommit(fn () => $this->images->deleteManagedImage($oldCover, 'home-profiles'));
                }
            }

            if ($newPicture !== null) {
                $previous = $user->avatar_url;
                $user->update(['avatar_url' => $newPicture]);
                $this->changes->identity($user, 'user.settings.profile_picture_updated', 'avatar_url', $previous, $newPicture, 'general.profile_picture');
                DB::afterCommit(fn () => $this->images->deleteManagedImage($previous, 'users'));
            }

            return $user->avatar_url;
        });
    }

    public function rename(User $user, string $name): void
    {
        $previous = $user->name;
        $user->update(['name' => $name]);
        $this->changes->identity($user, 'user.settings.username_updated', 'name', $previous, $name, 'general.username');
    }
}
