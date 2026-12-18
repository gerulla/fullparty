<?php

namespace App\Services\Runs;

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\Group;
use App\Models\GuestAccount;
use App\Services\Groups\ActivitySlotKind;
use App\Services\Groups\ActivitySlotStateTokenService;

final class RunOverviewParticipation
{
    public function __construct(
        private readonly ActivitySlotKind $slotKind,
        private readonly ActivitySlotStateTokenService $slotState,
    ) {}

    /** @return array<string, mixed>|null */
    public function forViewer(Group $group, Activity $activity, ?int $userId, ?string $guestToken = null, ?GuestAccount $guest = null, ?int $requestedId = null): ?array
    {
        if ($userId === null) {
            $application = null;
            if ($guestToken && $activity->allow_guest_applications && ! $activity->isArchived()) {
                $application = $activity->applications()->whereNull('user_id')->where('guest_access_token', $guestToken)
                    ->when($requestedId !== null, fn ($query) => $query->whereKey($requestedId))
                    ->whereIn('status', ActivityApplication::ACTIVE_STATUSES)->first();
            }
            $application ??= $guest?->applications()->where('activity_id', $activity->id)
                ->when($requestedId !== null, fn ($query) => $query->whereKey($requestedId))
                ->orderByRaw('CASE WHEN status = ? THEN 1 ELSE 0 END', [ActivityApplication::STATUS_WITHDRAWN])
                ->latest('id')->first();
            if (! $application) {
                return null;
            }
            $guestToken = $activity->allow_guest_applications && ! $activity->isArchived()
                && in_array($application->status, ActivityApplication::ACTIVE_STATUSES, true) ? $application->guest_access_token : null;
        } else {
            $application = $activity->latestApplicationForUser($userId);
        }

        $application?->loadMissing('selectedCharacter:id,user_id,name,avatar_url,world,datacenter');

        $slots = $activity->relationLoaded('slots') ? $activity->slots : $activity->slots()
            ->when($userId === null, fn ($query) => $query->where('assigned_character_id', $application->selected_character_id),
                fn ($query) => $query->whereHas('assignedCharacter', fn ($character) => $character->where('user_id', $userId)))
            ->with(['assignedCharacter', 'assignments'])->get();
        $ownedSlots = $slots->filter(function (ActivitySlot $slot) use ($userId, $application): bool {
            if ($userId === null) {
                return $this->slotState->resolveActiveAssignment($slot)?->application_id === $application->id
                    && $slot->assigned_character_id === $application->selected_character_id;
            }
            if ((int) $slot->assignedCharacter?->user_id !== $userId) {
                return false;
            }

            $assignment = $this->slotState->resolveActiveAssignment($slot);
            if ($assignment?->application_id !== null) {
                return $application && (int) $assignment->application_id === (int) $application->id
                    && in_array($application->status, ActivityApplication::ACTIVE_STATUSES, true);
            }

            // Older manual placements can have an occupant without assignment history.
            return $assignment !== null || ! $slot->assignments->contains('character_id', $slot->assigned_character_id);
        });
        $slot = $application ? $ownedSlots->firstWhere('application_review_required_application_id', $application->id)
            ?? $ownedSlots->firstWhere('assigned_character_id', $application->selected_character_id) : null;
        $slot ??= $ownedSlots->first();

        if (! $application && ! $slot) {
            return null;
        }

        $character = $application?->selectedCharacter;
        if ((int) $character?->user_id !== $userId) {
            $character = null;
        }
        $canOpenApplication = $application && ! $activity->isArchived() && $application->status !== ActivityApplication::STATUS_WITHDRAWN
            && ($userId !== null || $guestToken !== null);
        // Marking someone missing clears the slot but retains the application decision.
        $markedMissing = ! $slot && $character && in_array($application->status, [ActivityApplication::STATUS_ASSIGNED, ActivityApplication::STATUS_ON_BENCH], true)
            && $activity->slotAssignments()->where('character_id', $character->id)
                ->where(fn ($query) => $query->where('application_id', $application->id)->orWhereNull('application_id'))
                ->orderByDesc('id')->value('attendance_status') === ActivitySlotAssignment::STATUS_MISSING;

        return [
            'application' => $application ? [
                'status' => $application->status,
                'marked_missing' => $markedMissing,
                'character_name' => $application->applicant_character_name ?? $character?->name,
                'avatar_url' => $application->applicant_avatar_url ?? $character?->avatar_url,
                'world' => $application->applicant_world ?? $character?->world,
                'datacenter' => $application->applicant_datacenter ?? $character?->datacenter,
                'can_edit' => $application->isEditableFor($activity),
                'url' => $canOpenApplication ? route('groups.activities.application', [$group, $activity]) : null,
                'view_url' => match (true) {
                    $userId !== null => route('groups.activities.application', ['group' => $group, 'activity' => $activity, 'view' => 'status']),
                    $guestToken !== null => route('groups.activities.application.status', [$group, $activity, $guestToken]),
                    default => null,
                },
                ...($guestToken !== null && $userId === null ? ['guest_access_token' => $guestToken] : []),
            ] : null,
            'placement' => $slot ? [
                'slot_id' => $slot->id,
                'slot_kind' => $this->slotKind->isBench($slot) ? ActivitySlot::SLOT_KIND_BENCH : ($slot->slot_kind ?? ActivitySlot::SLOT_KIND_ROSTER),
                'group_label' => $slot->filled_group_label ?? $slot->group_label ?? ['en' => $slot->group_key],
                'slot_label' => $slot->slot_label ?? ['en' => $slot->slot_key],
                'position_in_group' => $slot->position_in_group,
                'character_name' => $slot->assignedCharacter->name,
            ] : null,
        ];
    }
}
