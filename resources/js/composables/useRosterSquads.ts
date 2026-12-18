import { computed, inject, provide, type ComputedRef, type InjectionKey } from 'vue'
import { rosterSquads } from '@/utils/rosterSquads'
import type { ActivityDetails, RosterSquadStatus } from '@/Types/ActivityManagement'

type SquadIndex = ReturnType<typeof rosterSquads>
const key: InjectionKey<{
    index: ComputedRef<SquadIndex>
    status: (slotId: number) => RosterSquadStatus | undefined
    dimmed: (slotId: number) => boolean
}> = Symbol('roster-squads')

export function provideRosterSquads(activity: () => ActivityDetails | null, previewSlotId: () => number | null) {
    const index = computed(() => rosterSquads(activity()?.squad_members ?? [], activity()?.slots ?? []))
    const selected = computed(() => index.value.bySlot.get(previewSlotId() ?? -1))
    const context = {
        index,
        status: (slotId: number) => index.value.bySquad.get(index.value.bySlot.get(slotId) ?? -1)?.status,
        dimmed: (slotId: number) => selected.value !== undefined && selected.value !== index.value.bySlot.get(slotId),
    }
    provide(key, context)
    return context
}

export const useRosterSquads = () => inject(key, null)
