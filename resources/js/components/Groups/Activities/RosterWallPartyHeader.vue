<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivitySlot } from '@/Types/ActivityRoster'
import ActivityPartyCompositionApplyAllButton from './ActivityPartyCompositionApplyAllButton.vue'
import ActivityPartyCompositionPresetSelect from './ActivityPartyCompositionPresetSelect.vue'

const props = defineProps<{
    label: string
    groupKey: string
    slots: ActivitySlot[]
    groupSlug: string
    activityId: number
    canEdit: boolean
    canCheckIn: boolean
    canApplyToAll: boolean
    stacked?: boolean
}>()
const emit = defineEmits<{ slotsUpdated: [slots: ActivitySlot[]]; checkIn: [] }>()
const { t } = useI18n()
const occupied = computed(() => props.slots.filter(slot => slot.assigned_character_id !== null))
const canCheckInParty = computed(() => props.canCheckIn && occupied.value.some(slot => slot.attendance_status !== 'checked_in'))
</script>

<template>
    <header class="flex min-h-11 items-center gap-2" :class="stacked ? 'mb-2' : 'border-t-2 border-default px-1'">
        <h3 class="min-w-0 text-sm font-bold text-highlighted">{{ label }}</h3>
        <span class="text-xs tabular-nums text-muted">{{ occupied.length }}/{{ slots.length }}</span>
        <UPopover :content="{ align: 'end', side: 'bottom' }">
            <UButton color="neutral" variant="ghost" size="sm" icon="i-lucide-sliders-horizontal"
                class="ms-auto shrink-0 rounded-lg" :aria-label="label + ' · ' + t('groups.activities.management.wall.party_options')" />
            <template #content>
                <div class="grid w-64 gap-2 p-3 dark:[--ui-primary:var(--color-brand-400)]">
                    <p class="px-1 text-sm font-semibold text-highlighted">{{ label }}</p>
                    <ActivityPartyCompositionPresetSelect :group-slug="groupSlug" :activity-id="activityId"
                        :group-key="groupKey" :slots="slots" :disabled="!canEdit"
                        @slots-updated="emit('slotsUpdated', $event)" />
                    <ActivityPartyCompositionApplyAllButton v-if="canApplyToAll" :group-slug="groupSlug"
                        :activity-id="activityId" :source-group-key="groupKey" :disabled="!canEdit"
                        @slots-updated="emit('slotsUpdated', $event)" />
                    <UButton color="neutral" variant="ghost" size="sm" icon="i-lucide-user-check"
                        :label="t('groups.activities.management.roster.check_in_all')" :disabled="!canCheckInParty"
                        @click="emit('checkIn')" />
                </div>
            </template>
        </UPopover>
    </header>
</template>
