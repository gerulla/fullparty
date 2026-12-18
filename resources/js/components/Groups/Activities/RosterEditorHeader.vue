<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RosterEditorBanner from './RosterEditorBanner.vue'
import RosterRunNextAction from './RosterRunNextAction.vue'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'
import { getActivityStatusMeta } from '@/utils/activityStatusMeta'
import { isArchivedActivityStatus } from '@/utils/activityLifecycle'
import type { ActivityDetails, RosterEditorPage, RosterEditorTab } from '../../../Types/ActivityManagement'
import type { ActivityStatus } from '@/Types/ActivityCore'

const props = defineProps<{
    run: ActivityDetails
    stage: ActivityStatus
    title: string
    activityType: string
    assigned: number
    group: RosterEditorPage['group']
}>()
const section = defineModel<RosterEditorTab>({ required: true })
const emit = defineEmits<{ schedule: []; publish: []; complete: []; overview: []; partyFinder: [] }>()
const { t } = useI18n()
const { formatDateTime, formatTimeWithMode } = useDateTimeFormat()
const status = computed(() => getActivityStatusMeta(props.stage))
const bannerUrl = computed(() => props.run.banner_image_url || props.run.small_image_url)
const organizer = computed(() => props.run.organized_by_character || props.run.organized_by)
const facts = computed(() => [
    { key: 'organizer', icon: 'i-lucide-user-round', label: t('groups.activities.management.organizer'), value: organizer.value?.name || t('groups.activities.cards.no_organizer') },
    { key: 'start', icon: 'i-lucide-calendar-days', label: t('groups.activities.create.summary.starts_at'), value: props.run.starts_at
        ? formatDateTime(props.run.starts_at, { day: 'numeric', month: 'short', year: 'numeric' }) + ' · ' + formatTimeWithMode(props.run.starts_at)
        : t('groups.activities.cards.no_time') },
    { key: 'duration', icon: 'i-lucide-clock-3', label: t('groups.activities.create.summary.duration'), value: props.run.duration_hours
        ? t('groups.activities.create.summary.duration_value', { count: props.run.duration_hours }) : t('groups.activities.management.overview.no_duration') },
    ...(props.run.needs_application && !props.run.external_signup_url ? [{ key: 'applicants', icon: 'i-lucide-inbox', label: t('groups.activities.management.overview.applicants'),
        value: t('groups.activities.management.overview.pending_applicants', { count: props.run.pending_application_count }) }] : []),
    ...(!props.run.external_signup_url ? [{ key: 'roster', icon: 'i-lucide-users', label: t('groups.activities.overview.meta.roster'), value: t('groups.activities.management.overview.assigned', { assigned: props.assigned, total: props.run.slot_count }) }] : []),
])
const tabs = computed(() => [
    { value: 'roster', label: t('groups.activities.management.editor_tabs.roster'), icon: 'i-lucide-layout-grid' },
    { value: 'assignments', label: t('groups.activities.management.editor_tabs.assignments'), icon: 'i-lucide-user-round-check' },
    { value: 'operations', label: t('groups.activities.management.editor_tabs.operations'), icon: 'i-lucide-settings-2', badge: props.run.management_warnings.length || undefined },
])
</script>

<template>
    <header class="dark:[--ui-primary:var(--color-brand-400)]">
        <RosterEditorBanner :group="group" :activity-type="activityType" :image="bannerUrl">
            <template #heading>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                    <h1 class="text-2xl leading-tight font-bold tracking-tight text-balance wrap-anywhere sm:text-3xl">{{ title }}</h1>
                    <UBadge v-if="run.external_signup_url" color="info" variant="subtle" icon="i-lucide-external-link" :label="t('external_runs.badge')" />
                    <UBadge :color="status.color" variant="subtle" class="shrink-0 rounded-md bg-elevation-1"
                        :icon="status.icon" :label="stage === 'ongoing' ? t('groups.activities.management.stages.live') : t(`groups.activities.statuses.${stage}`)" />
                </div>
            </template>
            <template #actions>
                <RosterRunNextAction :status="run.status" @schedule="emit('schedule')" @publish="emit('publish')"
                    @complete="emit('complete')" @overview="emit('overview')" />
                <UButton v-if="!run.external_signup_url && !isArchivedActivityStatus(run.status)" icon="i-lucide-radio" color="neutral" variant="soft"
                    class="rounded-lg bg-zinc-900/90 text-white ring ring-white/25 hover:bg-zinc-800"
                    :label="t('party_finder.publish.button')" @click="emit('partyFinder')" />
            </template>
            <template #facts>
                <div v-for="fact in facts" :key="fact.key" class="min-w-0">
                    <dt class="text-xs font-medium text-white/75">{{ fact.label }}</dt>
                    <dd class="mt-1 flex items-center gap-1.5 text-sm leading-snug font-semibold text-white tabular-nums">
                        <UAvatar v-if="fact.key === 'organizer' && organizer?.avatar_url" :src="organizer.avatar_url" icon="i-lucide-user-round" alt="" class="size-5 shrink-0" />
                        <UIcon v-else :name="fact.icon" class="size-4 shrink-0 text-white/80" />
                        <time v-if="fact.key === 'start' && run.starts_at" :datetime="run.starts_at">{{ fact.value }}</time>
                        <span v-else class="wrap-anywhere">{{ fact.value }}</span>
                    </dd>
                </div>
            </template>
            <template v-if="run.description || run.notes" #notes>
                <div class="min-w-0 space-y-1 lg:col-span-2">
                    <p class="text-xs font-medium text-white/75">{{ t('groups.activities.overview.host_note') }}</p>
                    <p v-for="note in new Set([run.description, run.notes].filter(Boolean))" :key="note" class="max-w-prose whitespace-pre-wrap wrap-anywhere text-sm leading-relaxed text-white">{{ note }}</p>
                </div>
            </template>
        </RosterEditorBanner>
        <UTabs v-if="!run.external_signup_url" v-model="section" :items="tabs" :content="false" variant="link" class="mt-2"
            :aria-label="t('groups.activities.management.editor_tabs.navigation')"
            :ui="{
                list: 'w-full items-stretch justify-start gap-0 border-b border-default p-0',
                trigger: 'min-w-0 flex-1 justify-center gap-1 px-1 py-2 text-xs max-sm:min-h-11 sm:flex-none sm:gap-2 sm:px-4 sm:py-3 sm:text-sm',
                label: 'max-sm:sr-only whitespace-normal text-center leading-tight',
                leadingIcon: 'size-5 shrink-0 sm:size-4',
            }" />
    </header>
</template>
