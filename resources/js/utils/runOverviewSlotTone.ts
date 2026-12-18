import type { ActivitySlot, RosterCompositionTone } from '@/Types/ActivityRoster'
import type { AllianceProgressStatus } from '@/Types/AllianceProgress'
import { emptyCompositionSlotToneClass } from '@/utils/activityCompositionHints'
import { allianceProgressTones } from '@/utils/allianceProgress'
import { compositionSlotColors } from '@/utils/rosterComposition'

const plainRangedDps = 'border-red-600 bg-red-200 dark:border-rose-400/70 dark:bg-rose-400/10'

export function runOverviewSlotTone({ slot, roleHighlights, compositionTone, progressStatus }: {
    slot: ActivitySlot
    roleHighlights: boolean
    compositionTone?: RosterCompositionTone
    progressStatus?: AllianceProgressStatus | null
}): string {
    if (compositionTone) return compositionSlotColors[compositionTone]
    const assigned = slot.assigned_character_id !== null
    if (progressStatus && assigned) return allianceProgressTones[progressStatus].slot

    const job = slot.field_values.find(field => field.source === 'character_classes')
    const role = job?.display_meta?.role
    switch (typeof role === 'string' ? role.trim().toLowerCase() : null) {
        case 'tank':
            return 'border-blue-600 bg-blue-200 dark:border-blue-500/70 dark:bg-blue-500/10'
        case 'healer':
            return 'border-emerald-700 bg-emerald-200 dark:border-emerald-500/70 dark:bg-emerald-500/10'
        case 'melee dps':
            return roleHighlights
                ? 'border-rose-600 bg-rose-200 dark:border-rose-400/70 dark:bg-rose-400/10'
                : 'border-red-600 bg-red-200 dark:border-red-900/70 dark:bg-red-950/20'
        case 'physical ranged dps':
            return roleHighlights
                ? 'border-amber-700 bg-amber-200 dark:border-yellow-400/70 dark:bg-yellow-400/10'
                : plainRangedDps
        case 'magic ranged dps':
            return roleHighlights
                ? 'border-violet-600 bg-violet-200 dark:border-violet-400/70 dark:bg-violet-400/10'
                : plainRangedDps
    }

    if (assigned) return 'border-primary/40 bg-primary/10'
    const hint = slot.is_bench ? null : emptyCompositionSlotToneClass(slot, 'overview')
    return hint ?? 'border-dashed border-default bg-elevated/50'
}
