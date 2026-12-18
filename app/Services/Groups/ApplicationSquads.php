<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivityApplication;
use Illuminate\Support\Str;

class ApplicationSquads
{
    public function rosterMembers(Activity $activity): array
    {
        $members = $activity->applications
            ->whereIn('status', ActivityApplication::ACTIVE_STATUSES)
            ->whereNotNull('squad_id');
        $members->whereNull('applicant_character_name')->loadMissing('selectedCharacter:id,name');

        return $members->map(fn (ActivityApplication $application) => $this->rosterMember($application))->values()->all();
    }

    public function rosterMember(ActivityApplication $application): array
    {
        return [
            'application_id' => $application->id,
            'squad_id' => $application->squad_id,
            'name' => $application->applicant_character_name ?? $application->selectedCharacter?->name,
        ];
    }

    public function supported(Activity $activity): bool
    {
        return ($activity->activityTypeVersion?->rosterCapacity() ?? 0) > 8;
    }

    /** @return list<string>|null */
    public function options(Activity $activity): ?array
    {
        if (! $this->supported($activity)) {
            return null;
        }

        return $activity->squads()
            ->whereHas('applications', fn ($query) => $query->whereIn('status', ActivityApplication::ACTIVE_STATUSES))
            ->orderBy('normalized_name')
            ->pluck('name')->all();
    }

    /** An omitted field preserves the selection when older clients edit an application. */
    public function selection(Activity $activity, array $validated): array
    {
        if (! array_key_exists('squad', $validated)) {
            return [];
        }

        $name = $validated['squad'];
        $squad = filled($name) ? $activity->squads()->firstOrCreate(
            ['normalized_name' => Str::lower($name)],
            ['name' => $name],
        ) : null;

        return ['squad_id' => $squad?->id];
    }
}
