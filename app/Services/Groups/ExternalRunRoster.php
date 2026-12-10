<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\User;
use App\Services\Integrations\DiscordGuildRunsChangedService;
use App\Services\Notifications\RunNotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ExternalRunRoster
{
    public function __construct(
        private readonly GroupActivityAuditService $audit,
        private readonly DiscordGuildRunsChangedService $discord,
        private readonly RunNotificationService $notifications,
    ) {}

    public function save(Activity $activity, User $actor, array $fields, bool $publish): void
    {
        $upload = $fields['image'] ?? null;
        $newPath = $upload instanceof UploadedFile ? $upload->store('external-rosters/'.$activity->group_id, 'local') : null;
        abort_if($newPath === false, 503);

        try {
            [$run, $previousPath, $changes] = DB::transaction(function () use ($activity, $newPath, $fields, $publish, $actor) {
                $run = Activity::query()->lockForUpdate()->findOrFail($activity->id);
                abort_unless($run->isExternal(), 404);
                abort_unless($publish ? $run->canBeMarkedAssigned() : $run->canBeCompleted(), 409);
                $previousPath = $run->external_roster_image_path;
                $imagePath = $newPath ?? (($fields['remove_image'] ?? false) ? null : $previousPath);
                if (! $imagePath && blank($fields['url'] ?? null) && blank($fields['message'] ?? null)) {
                    throw ValidationException::withMessages(['roster' => __('external_runs.required_roster')]);
                }
                $run->fill([
                    'external_roster_image_path' => $imagePath,
                    'external_roster_url' => $fields['url'] ?? null,
                    'external_roster_message' => $fields['message'] ?? null,
                ]);
                if ($publish) {
                    $run->status = Activity::STATUS_ASSIGNED;
                }
                $changes = [];
                foreach ($run->getDirty() as $key => $value) {
                    $changes[$key] = ['old' => $run->getOriginal($key), 'new' => $value];
                }
                if ($changes) {
                    $run->save();
                    $this->audit->logActivityUpdated($run, $actor, $changes);
                }

                return [$run, $previousPath, $changes];
            }, attempts: 3);
        } catch (\Throwable $exception) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }

        if ($changes) {
            DB::afterCommit(function () use ($run, $actor, $previousPath, $publish) {
                if ($previousPath && $previousPath !== $run->external_roster_image_path) {
                    Storage::disk('local')->delete($previousPath);
                }
                $this->discord->notifyChanged($run);
                $this->notifications->notifyExternalRoster($run, $actor, $publish);
            });
        }
    }

    /** @param list<string> $paths */
    public function removeImages(array $paths): void
    {
        if ($paths !== []) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
        }
    }

    public static function present(Activity $activity): ?array
    {
        if (! $activity->isExternal() || ! ($activity->external_roster_image_path || $activity->external_roster_url || $activity->external_roster_message)) {
            return null;
        }

        return [
            'image_url' => $activity->external_roster_image_path
                ? route('groups.activities.external-roster.image', [$activity->group, $activity]) : null,
            'url' => $activity->external_roster_url,
            'message' => $activity->external_roster_message,
        ];
    }
}
