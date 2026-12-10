<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { BadgeProps } from '@nuxt/ui'
import type { ActivitySlot } from '@/Types/ActivityRoster'
import type { RosterSquadStatus } from '@/Types/ActivityManagement'
import TentativeJobIcon from './TentativeJobIcon.vue'
import ActivitySlotApplicationMatches from './ActivitySlotApplicationMatches.vue'
import ActivitySlotCompositionHintBadge from './ActivitySlotCompositionHintBadge.vue'

const props = defineProps<{
    slot: ActivitySlot
    squadStatus?: RosterSquadStatus
    label: string
    shortLabel: string
    draggable: boolean
    status: { color: BadgeProps['color']; icon: string; label: string }
    fields: { id: number; label: string; value: string; source: string | null }[]
    jobs: { label: string; icon: string | null; tentative?: boolean }[]
    markers: { key: string; icon: string; label: string; iconClass: string; rotationClass: string }[]
    nameClass: string
}>()
const { t } = useI18n()
const leader = computed(() => props.markers.find(marker => marker.key === 'host' || marker.key === 'raid-leader'))
const otherMarkers = computed(() => props.markers.filter(marker => marker !== leader.value))

function shortFieldLabel(source: string | null, label: string) {
    if (source === 'raid_positions') return 'RP'
    if (source === 'bozja_holsters') return 'H'
    return label.trim().split(/\s+/).slice(0, 3).map(word => word.charAt(0)).join('').toLocaleUpperCase()
}
</script>

<template>
    <div class="grid min-w-0 content-start gap-2">
        <div class="slot-heading" :class="{ 'empty-heading': !slot.assigned_character }">
            <div class="slot-address flex min-w-0 items-center gap-x-1 text-[11px] font-semibold tracking-wide text-toned uppercase" :title="label">
                <UIcon v-if="draggable" name="i-lucide-grip-vertical" class="size-3.5 shrink-0 text-muted" />
                <span class="full-label">{{ label }}</span>
                <span class="short-label" aria-hidden="true">{{ shortLabel }}</span>
            </div>
            <div v-if="slot.application_matches?.length || squadStatus" class="slot-matches flex">
                <ActivitySlotApplicationMatches :matches="slot.application_matches" :squad-status="squadStatus" compact />
            </div>
            <UBadge v-if="slot.assigned_character" :color="status.color" variant="subtle" size="xs"
                class="slot-status ms-auto rounded px-1.5 text-[10px]" :title="status.label">
                <span class="status-text">{{ status.label }}</span>
                <UIcon :name="status.icon" class="status-icon size-3.5" aria-hidden="true" />
            </UBadge>
        </div>
        <template v-if="slot.assigned_character">
            <div class="slot-player" :class="{ 'slot-player--tentative': jobs.some(job => job.tentative) }">
                <div class="relative inline-flex">
                    <UAvatar :src="slot.assigned_character.avatar_url || undefined" :alt="slot.assigned_character.name" size="sm" />
                    <span v-if="leader" role="img" :aria-label="leader.label" :title="leader.label"
                        class="absolute -start-2.5 -top-3.5 grid size-7 place-items-center">
                        <UIcon :name="leader.icon" class="size-full" :class="[leader.iconClass, leader.rotationClass]" />
                    </span>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-sm leading-tight font-semibold wrap-anywhere" :class="nameClass || 'text-highlighted'">{{ slot.assigned_character.name }}</p>
                    <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-xs text-muted">
                        <span>{{ slot.assigned_character.world }}</span>
                        <span v-for="marker in otherMarkers" :key="marker.key" :title="marker.label" class="inline-flex items-center gap-1">
                            <UIcon :name="marker.icon" class="size-4" :class="marker.iconClass" />
                            <span class="full-label">{{ marker.label }}</span>
                        </span>
                    </div>
                </div>
                <div v-if="jobs.length" class="slot-jobs flex min-w-0 flex-wrap items-center gap-1">
                    <template v-for="job in jobs" :key="job.label">
                        <TentativeJobIcon v-if="job.tentative" :icon="job.icon" :label="job.label" class="size-7" />
                        <img v-else-if="job.icon" :src="job.icon" :alt="job.label" :title="job.label" draggable="false" class="object-contain" :class="jobs.some(option => option.tentative) ? 'size-7' : 'size-5'" />
                        <span v-else class="text-xs text-toned">{{ job.label }}</span>
                    </template>
                </div>
            </div>
            <dl v-if="fields.length" class="grid gap-1">
                <div v-for="field in fields" :key="field.id" class="slot-field flex flex-wrap items-baseline justify-between gap-x-1.5 text-xs leading-snug" :title="field.label">
                    <dt class="text-muted">
                        <span class="full-label">{{ field.label }}</span>
                        <abbr class="short-label no-underline" aria-hidden="true" :title="field.label">{{ shortFieldLabel(field.source, field.label) }}</abbr>
                    </dt>
                    <dd class="font-semibold wrap-anywhere text-toned">{{ field.value }}</dd>
                </div>
            </dl>
        </template>
        <div v-else class="flex min-h-11 items-center gap-2">
            <span class="grid size-8 shrink-0 place-items-center rounded-full border border-dashed border-accented"><UIcon name="i-lucide-plus" class="size-4 text-muted" /></span>
            <div class="min-w-0">
                <p class="text-sm font-medium text-toned">{{ t('groups.activities.management.roster.empty_slot') }}</p>
                <ActivitySlotCompositionHintBadge v-if="!slot.is_bench && !slot.is_fill_in" :slot="slot" />
            </div>
        </div>
    </div>
</template>

<style scoped>
.slot-heading {
    display: flex;
    align-items: center;
    gap: .375rem;
}
.slot-player {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: .375rem;
}
.slot-status { flex-shrink: 0; }
.slot-matches { min-width: 0; }
.slot-field dd { margin-inline-start: auto; text-align: end; }
.short-label, .status-icon { display: none; }

@container (width < 20rem) {
    .slot-player--tentative { grid-template-columns: auto minmax(0, 1fr); }
    .slot-player--tentative .slot-jobs { grid-column: 1 / -1; }
}
@container (width < 17rem) {
    .full-label, .status-text { @apply sr-only; }
    .short-label { display: inline; }
    .status-icon { display: inline-block; }
    .slot-status { padding: .1875rem; }
}
@container (width < 12rem) {
    .slot-address, .slot-field dt { @apply sr-only; }
    .empty-heading { position: absolute; }
    .slot-player { grid-template-columns: auto minmax(0, 1fr); }
    .slot-jobs { grid-column: 1 / -1; }
    .slot-field dd { margin-inline-start: 0; text-align: start; }
}
</style>
