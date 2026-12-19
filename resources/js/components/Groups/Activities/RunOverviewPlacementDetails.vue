<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivitySlot } from '@/Types/ActivityRoster'
import { useRunOverviewPreferences } from '@/composables/useRunOverviewPreferences'
import { useRunOverviewSlotFields } from '@/composables/useRunOverviewSlotFields'
import { displayActivityPartyLabel } from '@/utils/activityPartyLabels'
import { localizedValue } from '@/utils/localizedValue'
import AssignedHolsterTrigger from './AssignedHolsterTrigger.vue'

const props = defineProps<{ slot: ActivitySlot }>()
const { t, locale } = useI18n()
const { numberedSecondaryPartiesEnabled } = useRunOverviewPreferences()
const { fields: slotFields } = useRunOverviewSlotFields(() => props.slot)

const fieldIcons: Record<string, string> = {
    character_classes: 'i-lucide-swords',
    raid_positions: 'i-lucide-crosshair',
    phantom_jobs: 'i-lucide-sparkles',
}

const details = computed(() => {
    const slot = props.slot
    const fields = slotFields.value.filter(field => field.value).map(field => ({
        key: field.key, label: field.label, value: field.value, image: field.iconUrl,
        icon: fieldIcons[field.source ?? ''] ?? 'i-lucide-list-checks',
        holsterFieldId: field.source === 'bozja_holsters' ? field.id : null,
    }))
    const groupKey = slot.is_fill_in ? slot.filled_group_key : slot.group_key
    const groupLabel = localizedValue(slot.is_fill_in ? slot.filled_group_label : slot.group_label, locale.value)
    if (slot.is_bench || (!groupLabel && !groupKey)) return fields

    const label = t('groups.activities.overview.board.party_label')
    const party = displayActivityPartyLabel(groupKey ?? '', groupLabel || groupKey || '', numberedSecondaryPartiesEnabled.value, label)
    return [{ key: 'placement-party', label, value: party, icon: 'i-lucide-users-round', image: null, holsterFieldId: null }, ...fields]
})
</script>

<template>
    <div v-if="details.length" class="@container">
        <dl class="grid grid-cols-1 gap-px overflow-hidden rounded-xl bg-elevation-3 ring-1 ring-elevation-3 @min-[16rem]:grid-cols-2 dark:bg-elevation-6 dark:ring-elevation-6">
            <div v-for="detail in details" :key="detail.key"
                class="min-w-0 bg-elevation-1 px-3 py-2.5 last:odd:col-span-full dark:bg-elevation-4">
                <dt class="text-xs font-medium text-muted">{{ detail.label }}</dt>
                <dd class="mt-1 flex items-center gap-2 text-sm font-semibold leading-snug text-highlighted">
                    <img v-if="detail.image" :src="detail.image" alt="" class="size-5 shrink-0 object-contain" />
                    <UIcon v-else :name="detail.icon" aria-hidden="true" class="size-5 shrink-0 text-muted" />
                    <AssignedHolsterTrigger v-if="detail.holsterFieldId" :field-id="detail.holsterFieldId" :label="detail.value" class="wrap-anywhere" />
                    <span v-else class="min-w-0 wrap-anywhere">{{ detail.value }}</span>
                </dd>
            </div>
        </dl>
    </div>
</template>
