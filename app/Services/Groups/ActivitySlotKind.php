<?php

namespace App\Services\Groups;

use App\Models\ActivitySlot;
use Illuminate\Database\Eloquent\Builder;

class ActivitySlotKind
{
    public const FILL_IN_GROUP_KEY = 'fill-ins';

    public static function mainRosterQuery(Builder $query): Builder
    {
        return $query->where(fn (Builder $slots) => $slots->whereNull('slot_kind')
            ->orWhereNotIn('slot_kind', [ActivitySlot::SLOT_KIND_BENCH, ActivitySlot::SLOT_KIND_FILL_IN]))
            ->where(fn (Builder $slots) => $slots->whereNull('group_key')->orWhere('group_key', '!=', ActivitySlotBench::GROUP_KEY));
    }

    public function isBench(ActivitySlot $slot): bool
    {
        return $slot->slot_kind === ActivitySlot::SLOT_KIND_BENCH
            || $slot->group_key === ActivitySlotBench::GROUP_KEY;
    }

    public function isFillIn(ActivitySlot $slot): bool
    {
        return $slot->slot_kind === ActivitySlot::SLOT_KIND_FILL_IN;
    }

    public function isMainRoster(ActivitySlot $slot): bool
    {
        return ! $this->isBench($slot) && ! $this->isFillIn($slot);
    }

    /** @return array<string, string> Designation keys and their slot columns. */
    public function designationColumns(ActivitySlot $slot): array
    {
        return match (true) {
            $this->isBench($slot) => [],
            $this->isFillIn($slot) => [ActivitySlot::DESIGNATION_RAID_LEADER => ActivitySlot::designationColumn(ActivitySlot::DESIGNATION_RAID_LEADER)],
            default => ActivitySlot::DESIGNATION_COLUMN_MAP,
        };
    }

    /** @param array<string, bool> $incoming */
    public function designationsForAssignee(ActivitySlot $slot, array $incoming): array
    {
        $allowed = $slot->assigned_character_id ? array_flip($this->designationColumns($slot)) : [];

        return array_intersect_key($incoming, $allowed) + ActivitySlot::emptyDesignationState();
    }
}
