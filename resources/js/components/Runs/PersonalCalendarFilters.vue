<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivityIndexItem } from '@/Types/ActivityCore'
import type { CalendarFilterOption, CalendarFilterStatus, PersonalCalendarFilters } from '@/Types/PersonalCalendar'
import { availableActivityTypes } from '@/utils/activityTypes'
import { BOOKMARKED_RUN_META } from '@/utils/activityStatusMeta'
import { localizedValue } from '@/utils/localizedValue'
import { emptyCalendarFilters } from '@/utils/personalCalendarFilters'
import { RUN_PARTICIPATION_META } from '@/utils/runParticipationMeta'

const props = defineProps<{ runs: ActivityIndexItem[]; filters: PersonalCalendarFilters; activeCount: number }>()
const emit = defineEmits<{ change: [filters: PersonalCalendarFilters] }>()
const { t, locale } = useI18n()

function change<K extends keyof PersonalCalendarFilters>(key: K, value: PersonalCalendarFilters[K]) {
    emit('change', { ...props.filters, [key]: value })
}

const primaryStatuses: CalendarFilterStatus[] = ['assigned', 'pending', 'on_bench', 'bookmarked']
const otherStatuses = ['filled_in', 'checked_in', 'late', 'missing', 'declined', 'withdrawn', 'cancelled'] as const
const statusOptions = computed(() => {
    const present = new Set(props.runs.map(run => run.participation_status))
    const statuses = [...primaryStatuses, ...otherStatuses.filter(status => props.filters.statuses.includes(status) || present.has(status))]
    return statuses.map(value => {
        const meta = value === 'bookmarked' ? BOOKMARKED_RUN_META : RUN_PARTICIPATION_META[value]
        const label = value === 'bookmarked' ? t(BOOKMARKED_RUN_META.labelKey) : t(`runs.participation.statuses.${value}`)
        return { value, label, statusIcon: meta.icon, tone: meta.color }
    })
})

// A selection from another month must remain visible and removable.
function sortedOptions(selected: CalendarFilterOption[], current: CalendarFilterOption[]) {
    const unique = new Map([...selected, ...current].map(option => [option.id, option]))
    return [...unique.values()].sort((a, b) => a.label.localeCompare(b.label, locale.value))
}
const types = computed(() => sortedOptions(props.filters.activityTypes, availableActivityTypes(props.runs).map(type => ({
    id: type.id, label: localizedValue(type.draft_name, locale.value) || type.slug || t('groups.activities.cards.unknown_type'),
}))))
const groups = computed(() => sortedOptions(props.filters.groups, props.runs.flatMap(({ group }) =>
    group ? [{ id: group.id, label: group.name }] : [])))

const selectUi = {
    base: 'w-full rounded-lg bg-elevation-1 text-default ring-elevation-5 dark:bg-elevation-3 dark:ring-elevation-6',
    content: 'min-w-56 max-w-[calc(100vw-2rem)] rounded-lg',
    itemLabel: 'whitespace-normal break-words',
}
</script>

<template>
    <div class="grid min-w-0 gap-4 rounded-xl bg-elevation-1 p-4 dark:bg-elevation-2 [--ui-primary:var(--color-brand-700)] dark:[--ui-primary:var(--color-brand-400)]">
        <header class="flex items-center gap-2 border-b border-default/60 pb-3">
            <UIcon name="i-lucide-list-filter" class="size-4 text-muted" />
            <h2 class="flex-1 text-sm font-semibold text-highlighted">{{ t('runs.search.filters') }}</h2>
            <slot name="header-action" />
        </header>
        <UCheckboxGroup :model-value="filters.statuses" :items="statusOptions" :legend="t('my_runs.your_status')"
            :ui="{ legend: 'mb-2 text-sm font-semibold text-highlighted', fieldset: 'gap-y-2', label: 'cursor-pointer' }"
            @update:model-value="change('statuses', $event)">
            <template #label="{ item }">
                <span class="inline-flex items-center gap-2">
                    <UIcon :name="item.statusIcon" class="size-4" :style="{ color: item.tone === 'neutral' ? 'var(--ui-text)' : `var(--ui-${item.tone})` }" />
                    {{ item.label }}
                </span>
            </template>
        </UCheckboxGroup>
        <UFormField :label="t('groups.activities.activity_type_filter.label')" class="min-w-0">
            <USelectMenu :model-value="filters.activityTypes" :items="types" by="id" multiple :ui="selectUi" :aria-label="t('groups.activities.activity_type_filter.label')"
                :search-input="{ placeholder: t('runs.search.search_activities') }" :placeholder="t('groups.activities.activity_type_filter.all')"
                @update:model-value="change('activityTypes', $event)" />
        </UFormField>
        <UFormField :label="t('runs.search.group')" class="min-w-0">
            <USelectMenu :model-value="filters.groups" :items="groups" by="id" multiple :ui="selectUi" :aria-label="t('runs.search.group')"
                :search-input="{ placeholder: t('runs.search.search_groups') }" :placeholder="t('runs.search.any_group')"
                @update:model-value="change('groups', $event)" />
        </UFormField>
        <USwitch :model-value="filters.hostedByMe" :label="t('my_runs.hosted_by_me')" :ui="{ root: 'flex-row-reverse justify-between', label: 'cursor-pointer' }"
            class="border-t border-default/60 pt-4" @update:model-value="change('hostedByMe', $event)" />
        <UButton v-if="activeCount" color="primary" variant="link" size="sm" class="w-fit p-0"
            :label="t('runs.discovery.filters.reset')" @click="emit('change', emptyCalendarFilters())" />
    </div>
</template>
