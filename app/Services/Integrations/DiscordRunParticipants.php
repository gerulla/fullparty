<?php

namespace App\Services\Integrations;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\Character;
use App\Models\User;
use App\Services\Groups\ActivitySlotStateTokenService;
use Illuminate\Support\Collection;

final class DiscordRunParticipants
{
    public function __construct(private readonly ActivitySlotStateTokenService $placements) {}

    /**
     * @return array{
     *     users: Collection<int, array{user: User, character: ?Character, source: string, slot: ?ActivitySlot, application: ?ActivityApplication}>,
     *     guests: list<array{source: string, character: array{name: ?string, world: ?string, datacenter: ?string}}>
     * }
     */
    public function forRun(Activity $activity): array
    {
        $activity->loadMissing([
            'slots.assignedCharacter.user.discordUserIntegration',
            'slots.assignedCharacter.user.primaryCharacter',
            'slots.assignments' => fn ($query) => $query->whereNull('ended_at')
                ->select('id', 'activity_slot_id', 'character_id', 'application_id', 'assigned_at', 'ended_at'),
            'applications.user.discordUserIntegration',
            'applications.user.primaryCharacter',
            'applications.selectedCharacter:id,user_id,name,world,datacenter,avatar_url',
        ]);

        $applications = $activity->applications->keyBy('id');
        $placed = $applications->whereIn('status', [
            ActivityApplication::STATUS_ASSIGNED,
            ActivityApplication::STATUS_ON_BENCH,
        ]);
        $byCharacter = $placed->whereNotNull('selected_character_id')->keyBy('selected_character_id');
        $users = [];
        $guests = [];

        foreach ($activity->slots as $slot) {
            $character = $slot->assignedCharacter;
            if (! $character) {
                continue;
            }

            // A guest's character may have been claimed since the application was submitted.
            $assignment = $this->placements->resolveActiveAssignment($slot);
            $application = $assignment?->application_id
                ? $applications->get($assignment->application_id)
                : $byCharacter->get($character->id);
            if ($application) {
                $placed->forget($application->id);
            }

            $user = $application ? $application->user : $character->user;
            if (! $user) {
                $guests[$character->id] = $this->guest($character, $application, 'slot');

                continue;
            }

            $users[$user->id] ??= [
                'user' => $user,
                'character' => $character,
                'source' => 'slot',
                'slot' => $slot,
                'application' => null,
            ];
        }

        foreach ($placed as $application) {
            if (! $application->user) {
                $key = $application->selected_character_id ?? 'application:'.$application->id;
                $guests[$key] ??= $this->guest($application->selectedCharacter, $application, 'application');

                continue;
            }

            $users[$application->user_id] ??= [
                'user' => $application->user,
                'character' => $application->selectedCharacter,
                'source' => 'application',
                'slot' => null,
                'application' => $application,
            ];
        }

        return ['users' => collect(array_values($users)), 'guests' => array_values($guests)];
    }

    private function guest(?Character $character, ?ActivityApplication $application, string $source): array
    {
        return [
            'source' => $source,
            'character' => [
                'name' => $character?->name ?? $application?->applicant_character_name,
                'world' => $character?->world ?? $application?->applicant_world,
                'datacenter' => $character?->datacenter ?? $application?->applicant_datacenter,
            ],
        ];
    }
}
