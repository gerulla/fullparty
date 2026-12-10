<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivityStatus } from '@/Types/ActivityCore'
import type { ActivityDetails } from '@/Types/ActivityManagement'
import { getRunStatusIcon } from '@/utils/runStatusIcons'
import { isArchivedActivityStatus, rosterEditorStage } from '@/utils/activityLifecycle'
import RosterRunNextAction from './RosterRunNextAction.vue'

const props = defineProps<{ run: ActivityDetails; stage: ActivityStatus; now: number }>()
const emit = defineEmits<{ schedule: []; publish: []; complete: [] }>()
const { t } = useI18n()
const base = 'groups.activities.management.stages.'
const inspected = ref<ActivityStatus | null>(null)
const selected = computed({
    get: () => inspected.value ?? props.stage,
    set: (value: ActivityStatus) => { inspected.value = value === props.stage ? null : value },
})
watch(() => props.stage, () => { inspected.value = null })

const sequence = computed<ActivityStatus[]>(() => [
    'draft', 'scheduled', 'assigned', 'upcoming', 'ongoing', props.stage === 'cancelled' ? 'cancelled' : 'complete',
])
const automatic = (value: ActivityStatus) => value === 'upcoming' || value === 'ongoing'
const label = (value: ActivityStatus) => value === 'ongoing' ? t(base + 'live') : t('groups.activities.statuses.' + value)
const archived = computed(() => isArchivedActivityStatus(props.stage))
function passed(value: ActivityStatus) {
    if (sequence.value.indexOf(value) >= sequence.value.indexOf(props.stage)) return false
    // Completion can be early; cancellation has no reliable timestamp for the timed stages.
    if (archived.value && automatic(value)) {
        if (props.stage !== 'complete' || !props.run.completed_at) return false
        const atCompletion = rosterEditorStage('assigned', props.run.starts_at, Date.parse(props.run.completed_at))
        return atCompletion === 'ongoing' || atCompletion === value
    }
    return true
}
const tabs = computed(() => sequence.value.map(value => ({
    value, label: label(value), done: passed(value), current: value === props.stage, auto: automatic(value),
    ui: { trigger: value === props.stage ? 'stage-current' : '' },
})))
const activeStep = computed(() => selected.value === props.stage)
const detailKey = computed(() => base + selected.value + '.')
const audience = computed(() => {
    if (selected.value === 'draft') return 'staff'
    if (!props.run.is_public) return 'members'
    return props.run.allow_guest_applications ? 'guests' : 'accounts'
})
const visibility = computed(() => selected.value === 'draft' ? 'draft' : props.run.is_public ? 'public' : 'members')
const applicationWindowClosed = computed(() => selected.value === 'ongoing'
    || (activeStep.value && props.run.starts_at !== null && Date.parse(props.run.starts_at) <= props.now))
const showGuestAccess = computed(() => visibility.value === 'public' && !isArchivedActivityStatus(selected.value)
    && (!props.run.needs_application || !applicationWindowClosed.value))
const joining = computed(() => {
    if (props.run.external_signup_url) return t('external_runs.method_help')
    const stage = selected.value
    if (stage === 'cancelled' && !props.run.needs_application) return t(base + 'joining.cancelled_slots')
    if (isArchivedActivityStatus(stage)) return t(base + 'joining.' + stage)
    const who = t(base + 'audience.' + audience.value)
    if (!props.run.needs_application) return t(base + 'joining.slot', { who })
    const start = props.run.starts_at
    if (applicationWindowClosed.value) {
        return t(base + 'joining.closed_at_start')
    }
    return t(base + (start ? 'joining.apply_until_start' : 'joining.apply'), { who })
})
const facts = computed(() => {
    return [
        { label: 'visibility', icon: 'i-lucide-eye', text: t(base + 'visibility.' + visibility.value) },
        { label: 'joining', icon: 'i-lucide-user-round-plus', text: joining.value },
        { label: 'notifications', icon: 'i-lucide-bell', text: t(props.run.external_signup_url ? 'external_runs.notifications' : detailKey.value + 'notice') },
    ]
})
const nextKey = computed(() => {
    if (props.run.external_signup_url && selected.value === 'scheduled') return 'external_runs.roster_help'
    if (props.run.external_signup_url && ['assigned', 'upcoming', 'ongoing'].includes(selected.value)) return 'external_runs.credit'
    if (selected.value === 'draft') return detailKey.value + (props.run.is_public ? 'next_public' : 'next_members')
    if (selected.value === 'scheduled' && !props.run.needs_application) return detailKey.value + 'next_slots'
    if (selected.value === 'assigned' && !props.run.starts_at) return base + 'no_start'
    return detailKey.value + 'next'
})
</script>

<template>
    <section class="min-w-0" :aria-label="t(base + 'title')">
        <UTabs v-model="selected" :items="tabs" variant="link" class="stage-tabs" :ui="{
            root: 'gap-3', list: 'grid w-full grid-cols-2 gap-1 border-0 p-0 sm:grid-cols-3 xl:grid-cols-6',
            indicator: 'hidden', trigger: 'stage-tab min-w-0 justify-start gap-0 border-0 px-3 py-2.5 text-start sm:px-4',
            label: 'relative z-1 block w-full min-w-0 whitespace-normal', content: 'outline-offset-2',
        }">
            <template #default="{ item }">
                <span class="flex items-start gap-2" :aria-current="item.current ? 'step' : undefined">
                    <UIcon :name="item.done ? 'i-lucide-circle-check' : item.current ? getRunStatusIcon(item.value) : 'i-lucide-circle'"
                        class="mt-0.5 size-4 shrink-0" :class="item.done ? 'text-success' : item.current ? 'text-primary' : 'text-muted'" />
                    <span class="min-w-0">
                        <span class="block text-sm leading-tight font-semibold text-highlighted">{{ item.label }}</span>
                        <span v-if="item.auto" class="mt-1 inline-flex items-center gap-1 rounded bg-elevated px-1.5 py-0.5 text-xs leading-none text-toned">
                            <UIcon name="i-lucide-clock-3" class="size-3" />{{ t(base + 'automatic') }}
                        </span>
                        <span v-else class="mt-0.5 block text-xs leading-snug text-muted">{{ t(base + item.value + '.caption') }}</span>
                    </span>
                </span>
            </template>
            <template #content>
                <div class="rounded-xl bg-elevation-1 p-4 ring ring-inset ring-default dark:bg-elevation-2 sm:p-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-semibold tracking-tight text-highlighted">{{ label(selected) }}</h2>
                        <UBadge color="neutral" variant="subtle" size="sm" class="rounded-md"
                            :label="t(base + (activeStep ? 'current' : passed(selected) ? 'previous' : 'preview'))" />
                    </div>
                    <p v-if="!run.external_signup_url" class="mt-1 text-sm leading-relaxed text-toned">
                        {{ t(detailKey + (selected === 'scheduled' && !run.needs_application ? 'host_slots' : 'host')) }}
                    </p>
                    <dl class="mt-4 grid overflow-hidden rounded-lg border border-default divide-y divide-default md:grid-cols-3 md:divide-x md:divide-y-0">
                        <div v-for="fact in facts" :key="fact.label" class="p-3 sm:p-4">
                            <dt class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm font-semibold text-highlighted">
                                <span class="inline-flex items-center gap-2">
                                    <UIcon :name="passed(selected) ? 'i-lucide-circle-check' : fact.icon"
                                        class="size-4 shrink-0" :class="passed(selected) ? 'text-success' : 'text-muted'" />
                                    {{ t(base + 'labels.' + fact.label) }}
                                </span>
                                <template v-if="fact.label === 'visibility' && visibility !== 'draft'">
                                    <UBadge color="neutral" variant="subtle" size="sm" class="rounded-md"
                                        :label="t('groups.activities.create.fields.visibility.' + (run.is_public ? 'public' : 'members_only'))" />
                                    <UBadge v-if="showGuestAccess && !run.external_signup_url" :color="run.allow_guest_applications ? 'success' : 'neutral'"
                                        variant="subtle" size="sm" class="rounded-md"
                                        :label="t(base + 'guest_access.' + (run.allow_guest_applications ? 'allowed' : 'sign_in'))" />
                                </template>
                            </dt>
                            <dd class="mt-1.5 text-sm leading-relaxed text-toned">{{ fact.text }}</dd>
                        </div>
                    </dl>
                    <template v-if="activeStep && !archived">
                        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center">
                            <UAlert class="min-w-0 flex-1 rounded-lg" variant="subtle"
                                :color="selected === 'draft' ? 'info' : 'warning'"
                                :icon="selected === 'draft' ? 'i-lucide-info' : 'i-lucide-triangle-alert'"
                                :description="t(nextKey)" />
                            <RosterRunNextAction :status="run.status" class="min-h-10 shrink-0 justify-center"
                                @schedule="emit('schedule')" @publish="emit('publish')" @complete="emit('complete')" />
                        </div>
                    </template>
                </div>
            </template>
        </UTabs>
    </section>
</template>

<style scoped>
.stage-tabs :deep(.stage-tab) {
    --edge: var(--ui-border-accented);
    --face: var(--ui-bg-muted);
    isolation: isolate;
    border-radius: var(--radius-lg);
    color: var(--ui-text);
}
.stage-tabs :deep(.stage-tab::before), .stage-tabs :deep(.stage-tab::after) {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: var(--edge);
    z-index: -1;
}
.stage-tabs :deep(.stage-tab::after) { inset: 1px; background: var(--face); }
.stage-tabs :deep(.stage-current) { --edge: var(--ui-primary); }
.stage-tabs :deep(.stage-tab[data-state=active]) {
    --edge: var(--ui-primary);
    --face: color-mix(in srgb, var(--ui-primary) 12%, var(--ui-bg-muted));
}
.stage-tabs :deep(.stage-tab[data-state=active]::after) { inset: 2px; }
.stage-tabs :deep(.stage-tab:hover) { --face: var(--ui-bg-accented); }
.stage-tabs :deep(.stage-tab:focus-visible) { outline: 2px solid var(--ui-primary); outline-offset: 1px; }
@media (min-width: 80rem) {
    .stage-tabs :deep(.stage-tab) {
        --shape: polygon(0 0, calc(100% - 11px) 0, 100% 50%, calc(100% - 11px) 100%, 0 100%, 10px 50%);
        padding-inline: 21px 16px;
    }
    .stage-tabs :deep(.stage-tab:first-of-type) { --shape: polygon(0 0, calc(100% - 11px) 0, 100% 50%, calc(100% - 11px) 100%, 0 100%); }
    .stage-tabs :deep(.stage-tab:last-of-type) { --shape: polygon(0 0, 100% 0, 100% 100%, 0 100%, 10px 50%); }
    .stage-tabs :deep(.stage-tab::before), .stage-tabs :deep(.stage-tab::after) { clip-path: var(--shape); }
}
</style>
