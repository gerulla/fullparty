<script setup lang="ts">
import TentativeJobIcon from './TentativeJobIcon.vue'
import { translatePhantomJobName } from '@/utils/characterJobTranslations'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivitySlot, ActivitySlotFieldValue } from '@/Types/ActivityRoster'
import { useRosterWallTone } from '@/composables/useRosterWallComposition'
import { useRosterSquads } from '@/composables/useRosterSquads'
import { useRunOverviewPreferences } from '@/composables/useRunOverviewPreferences'
import { emptyCompositionSlotToneClass } from '@/utils/activityCompositionHints'
import { useRunOverviewSlotFields } from '@/composables/useRunOverviewSlotFields'
import { runOverviewSlotTone } from '@/utils/runOverviewSlotTone'

const props = defineProps<{
    slot: ActivitySlot
    party: string
    icons: 'class' | 'phantom' | 'both'
    preview?: boolean
    expanded?: boolean
    locked?: boolean
    draggable?: boolean
    targeted?: boolean
}>()
const { t } = useI18n()
const { fields } = useRunOverviewSlotFields(() => props.slot)
const compositionTone = useRosterWallTone()
const squads = useRosterSquads()
const { plainDpsEnabled } = useRunOverviewPreferences()
const occupied = computed(() => props.slot.assigned_character_id != null)
const name = computed(() => occupied.value
    ? props.slot.assigned_character?.name || t('groups.activities.overview.board.assigned_member')
    : t('groups.activities.management.roster.empty_slot'))
const classField = computed(() => props.slot.field_values.find(field => field.source === 'character_classes'))
const phantomField = computed(() => props.slot.field_values.find(field => field.source === 'phantom_jobs'))
const tentativeJobs = computed(() => occupied.value ? phantomField.value?.tentative_phantom_jobs ?? [] : [])
const classIcon = computed(() => classField.value?.display_meta?.icon_url || classField.value?.display_meta?.flaticon_url)
const phantomIcon = computed(() => phantomField.value?.display_meta?.transparent_icon_url || phantomField.value?.display_meta?.icon_url || phantomField.value?.display_meta?.sprite_url)
function fieldName(field?: ActivitySlotFieldValue) {
    return fields.value.find(entry => entry.id === field?.id)?.value
}
const label = computed(() => [props.party + ' ' + props.slot.position_in_group, name.value,
    ...(tentativeJobs.value.length ? [t('groups.activities.management.tentative_jobs.status'), ...tentativeJobs.value.map(job => translatePhantomJobName(t, job, job.name))] : []),
    occupied.value && fieldName(classField.value), occupied.value && props.icons !== 'class' && fieldName(phantomField.value)].filter(Boolean).join(' · '))
const tone = computed(() => tentativeJobs.value.length ? 'border-orange-500 bg-orange-500/15' : occupied.value
    ? runOverviewSlotTone({ slot: props.slot, roleHighlights: !plainDpsEnabled.value, compositionTone: compositionTone?.(props.slot.id) })
    : emptyCompositionSlotToneClass(props.slot, 'overview', props.slot.shift_drop_class_roles ?? []) ?? 'border-default')
</script>

<template>
    <component :is="preview ? 'span' : 'button'" :type="preview ? undefined : 'button'" :aria-hidden="preview || undefined"
        :aria-label="preview ? undefined : label" :title="preview ? undefined : label" :disabled="!preview && locked || undefined"
        :data-summary-seat="preview ? undefined : slot.id" :data-roster-occupant="preview ? undefined : slot.assigned_character_id ?? undefined"
        :draggable="!preview && draggable && occupied && !locked"
        class="flex w-full min-w-0 items-center justify-center rounded-md"
        :class="[tone, occupied ? 'border-b-2' : 'border border-dashed', {
            'h-10': !expanded, 'h-16 px-1': expanded,
            'roster-squad-muted': squads?.dimmed(slot.id),
            'enabled:hover:brightness-110': !preview && !squads?.dimmed(slot.id),
            'focus-visible:outline-2 focus-visible:outline-primary': !preview,
            'ring-2 ring-primary': targeted,
        }]">
        <span v-if="occupied" class="flex min-w-0 max-w-full items-center justify-center" :class="tentativeJobs.length && icons !== 'class' ? 'grid! grid-cols-2 gap-0.5' : expanded ? 'gap-1' : 'gap-0.5'">
            <template v-if="icons !== 'phantom'">
                <img v-if="classIcon" :src="classIcon" :alt="fieldName(classField)" draggable="false" class="min-w-0 object-contain" :class="tentativeJobs.length && icons === 'both' ? 'size-4' : expanded ? 'size-7' : 'size-6'" />
                <UIcon v-else name="i-lucide-user-round" class="size-4 text-toned" />
            </template>
            <template v-if="icons !== 'class' && tentativeJobs.length">
                <TentativeJobIcon v-for="job in tentativeJobs" :key="job.id" :icon="job.icon_url"
                    :label="translatePhantomJobName(t, job, job.name)" :class="expanded ? 'size-6' : 'size-4 text-[10px]'" />
            </template>
            <img v-else-if="icons !== 'class' && phantomIcon" :src="phantomIcon" :alt="fieldName(phantomField)" draggable="false" class="min-w-0 object-contain" :class="expanded ? 'size-7' : 'size-6'" />
            <UIcon v-else-if="icons === 'phantom'" name="i-lucide-minus" class="size-4 text-muted" />
        </span>
        <UIcon v-else-if="!preview" name="i-lucide-plus" aria-hidden="true" class="text-toned" :class="expanded ? 'size-5' : 'size-4'" />
    </component>
</template>
