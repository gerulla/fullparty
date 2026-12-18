import { computed, inject, provide, ref, type InjectionKey } from 'vue'
import { useRosterSummary } from './useRosterSummary'
import { compositionSlotTones } from '@/utils/rosterComposition'
import type { ActivityRosterSummaryPreset, ActivitySlot, RosterCompositionTone } from '@/Types/ActivityRoster'

const wallToneKey: InjectionKey<(slotId: number) => RosterCompositionTone | undefined> = Symbol('roster-wall-tone')

export function useRosterWallTone() {
    return inject(wallToneKey, null)
}

export function provideRosterWallComposition(presets: () => ActivityRosterSummaryPreset[], slots: () => ActivitySlot[], numbered: () => boolean) {
    const selectedKey = ref<string | number>(0)
    const selected = computed(() => presets().find(preset => preset.key === selectedKey.value) ?? null)
    const { matches, localizedText, missingGroups } = useRosterSummary(() => selected.value, slots, numbered)
    const tones = computed(() => compositionSlotTones(matches.value))
    provide(wallToneKey, slotId => selected.value ? tones.value.get(slotId) ?? 'neutral' : undefined)
    const items = computed(() => presets().map(preset => ({ value: preset.key, label: localizedText(preset.label, preset.key) })))
    return { selectedKey, selected, items, missingGroups }
}
