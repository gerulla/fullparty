<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'
import type { RunCreationEditor } from '@/composables/useRunCreation'
import RunJoiningSummary from './RunJoiningSummary.vue'

const props = defineProps<{ editor: RunCreationEditor; full?: boolean }>()
const { t } = useI18n()
const { formatDateTime, formatTimeWithMode } = useDateTimeFormat()
const { form, fields } = props.editor
const label = (name: string) => t(`groups.activities.create.summary.${name}`)
const target = computed(() => fields.progPointItems.find(point => point.value === form.target_prog_point_key)?.label)
const rows = computed(() => {
    const result = []
    if (target.value) result.push({ label: label('target_prog_point'), value: target.value, icon: 'i-lucide-flag' })
    if (props.full || props.editor.activeStep !== 'activity') {
        result.push(
            { label: label('starts_at'), value: props.editor.startInstant ? formatDateTime(props.editor.startInstant, { dateStyle: 'medium' }) + ' · ' + formatTimeWithMode(props.editor.startInstant) : label('no_date'), icon: 'i-lucide-calendar-days' },
            { label: label('duration'), value: labelDuration.value, icon: 'i-lucide-clock' },
        )
        if (!props.full || !form.joining_instructions) result.push({ label: label('datacenter'), value: form.datacenter ?? '—', icon: 'i-lucide-database' })
    }
    if (form.frequency) result.push({
        label: t('groups.activities.repeats.title'), icon: 'i-lucide-repeat-2',
        value: [t('groups.activities.repeats.' + form.frequency), form.recurrence === 'count'
            ? t('groups.activities.repeats.total', { count: form.occurrences })
            : t('groups.activities.repeats.ongoing')].join(' · '),
    })
    if (form.frequency) result.push({
        label: t('groups.activities.repeats.schedule_ahead'), icon: 'i-lucide-calendar-check',
        value: props.editor.scheduledAhead === 0 ? t('groups.activities.repeats.all_drafts')
            : [t('groups.activities.repeats.scheduled_count', { count: props.editor.scheduledAhead, total: props.editor.calendarCount }),
                t('groups.activities.repeats.' + (form.auto_schedule ? 'daily_scheduling' : 'manual_scheduling'))].join(' · '),
    })
    if (props.full) result.push(
        { label: label('run_style'), value: t(`groups.activities.run_styles.${form.run_style}`), icon: 'i-lucide-swords' },
        { label: label('intensity'), value: t(`groups.activities.intensities.${form.intensity}`), icon: 'i-lucide-activity' },
        { label: label('min_item_level'), value: props.editor.itemLevelEnabled ? (form.min_item_level ?? '—') : label('min_item_level_disabled'), icon: 'i-lucide-layers' },
        { label: label('beginner_friendly'), value: t(form.beginner_friendly ? 'general.yes' : 'general.no'), icon: 'i-lucide-sprout' },
        { label: label('visibility'), value: label(form.is_public ? 'visibility_public' : 'visibility_private'), icon: 'i-lucide-eye' },
        { label: label('assignment'), value: form.externally_managed ? t('external_runs.badge') : label(form.needs_application ? 'assignment_application' : 'assignment_self_assign'), icon: 'i-lucide-users' },
        { label: label('status'), value: t(`groups.activities.statuses.${form.status}`), icon: 'i-lucide-calendar' },
    )
    if (props.full && form.is_public && !form.externally_managed) result.push({ label: label('guest_applications'), value: label(form.allow_guest_applications ? 'guest_applications_enabled' : 'guest_applications_disabled'), icon: 'i-lucide-user-plus' })
    return result
})
const labelDuration = computed(() => form.duration_hours ? t('groups.activities.create.summary.duration_value', { count: form.duration_hours }) : '—')
</script>

<template>
    <div class="space-y-5">
        <div v-if="editor.selected" class="flex items-center gap-3">
            <div class="grid size-14 shrink-0 place-items-center overflow-hidden rounded-lg bg-elevation-4">
                <img v-if="editor.artwork" :src="editor.artwork" alt="" class="size-full object-cover" />
                <UIcon v-else name="i-lucide-swords" class="size-6 text-muted" />
            </div>
            <div class="min-w-0">
                <p class="font-semibold leading-tight text-highlighted [overflow-wrap:anywhere]">{{ editor.title }}</p>
                <p v-if="form.title.trim()" class="mt-1 text-sm text-muted">{{ editor.activityName(editor.selected) }}</p>
                <p v-if="editor.selected.difficulty" class="mt-1 text-sm text-muted">{{ t(`groups.activities.difficulties.${editor.selected.difficulty}`) }}</p>
            </div>
        </div>
        <dl class="grid gap-x-6 gap-y-4 border-t border-default pt-4" :class="full && 'sm:grid-cols-2'">
            <div v-for="row in rows" :key="row.label" class="grid grid-cols-[1.25rem_1fr] items-start gap-x-2">
                <UIcon :name="row.icon" class="row-span-2 mt-1 size-4 text-muted" />
                <dt class="text-xs text-muted">{{ row.label }}</dt>
                <dd class="text-sm font-medium text-highlighted">{{ row.value }}</dd>
            </div>
            <div class="col-span-full grid grid-cols-[1.25rem_minmax(0,1fr)] items-start gap-x-2">
                <UIcon name="i-lucide-user-round" class="row-span-2 mt-1 size-4 text-muted" />
                <dt class="text-xs text-muted">{{ label('organizer') }}</dt>
                <dd class="mt-0.5 flex items-center gap-1.5 text-sm font-medium">
                    <UAvatar v-if="fields.selectedOrganizerCharacter" :src="fields.selectedOrganizerCharacter.avatar?.src" size="2xs" :alt="fields.selectedOrganizerCharacter.label" />
                    <span class="min-w-0 [overflow-wrap:anywhere]">{{ fields.selectedOrganizerCharacter?.label || editor.run?.organizer_name || label('no_organizer') }}</span>
                </dd>
            </div>
        </dl>
        <section v-if="full && form.joining_instructions" class="space-y-3 border-t border-default pt-4">
            <h3 class="font-semibold text-highlighted">{{ t('groups.activities.create.steps.joining.title') }}</h3>
            <RunJoiningSummary :instructions="form.joining_instructions" :datacenter="form.datacenter" />
        </section>
        <div v-if="full && form.notes.trim()" class="border-t border-default pt-4">
            <p class="text-xs text-muted">{{ label('notes') }}</p>
            <p class="mt-1 whitespace-pre-line text-sm [overflow-wrap:anywhere]">{{ form.notes }}</p>
        </div>
    </div>
</template>
