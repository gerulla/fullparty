import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { displayActivityPartyLabel } from '@/utils/activityPartyLabels'
import { localizedValue } from '@/utils/localizedValue'
import type { ActivitySlot } from '@/Types/ActivityRoster'

export function useRosterParties(slots: () => ActivitySlot[], numbered: () => boolean) {
    const { t, locale } = useI18n()
    const page = usePage()

    return computed(() => {
        const groups = new Map<string, { key: string; label: string; slots: ActivitySlot[] }>()
        const main = slots().filter(slot => !slot.is_bench && !slot.is_fill_in)
        const fallback = String(page.props.locale?.fallback ?? 'en')
        for (const slot of main.sort((left, right) => left.sort_order - right.sort_order)) {
            let group = groups.get(slot.group_key)
            if (!group) {
                const name = localizedValue(slot.group_label, locale.value, fallback) || slot.group_key
                const label = displayActivityPartyLabel(slot.group_key, name, numbered(), t('groups.activities.overview.board.party_label'))
                group = { key: slot.group_key, label, slots: [] }
                groups.set(group.key, group)
            }
            group.slots.push(slot)
        }
        return Array.from(groups.values())
    })
}
