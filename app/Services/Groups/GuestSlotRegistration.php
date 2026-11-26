<?php

namespace App\Services\Groups;

use App\Models\Activity;
use App\Models\ActivityApplication;

final class GuestSlotRegistration
{
    public function __construct(
        private readonly ActivityApplicationWithdrawalService $withdrawals,
        private readonly ActivitySlotSerializer $slots,
    ) {}

    public function find(Activity $activity, string $token): ?ActivityApplication
    {
        return $activity->applications()->whereNull('user_id')->where('is_self_assignment', true)
            ->where('guest_access_token', $token)->whereIn('status', ActivityApplication::ACTIVE_STATUSES)->first();
    }

    public function details(ActivityApplication $registration): array
    {
        $slot = $registration->activity->slots()->with(['assignedCharacter', 'fieldValues', 'assignments'])
            ->where('assigned_character_id', $registration->selected_character_id)
            ->whereHas('assignments', fn ($query) => $query->where('application_id', $registration->id)->whereNull('ended_at'))
            ->first();

        return [
            'registration_id' => $registration->id,
            'status' => $registration->status,
            'can_withdraw' => $this->withdrawals->applicationCanBeWithdrawn($registration->activity, $registration),
            'slot' => $slot ? $this->slots->serialize($slot) : null,
        ];
    }

    public function managementUrl(ActivityApplication $registration): string
    {
        return route('groups.activities.guest-self-assignments.show', [
            'group' => $registration->activity->group, 'activity' => $registration->activity_id,
            'accessToken' => $registration->guest_access_token,
        ]);
    }
}
