<script setup lang="ts">
import { computed, watch } from 'vue';
import { breakpointsTailwind, useBreakpoints, useNow } from '@vueuse/core';
import { useI18n } from 'vue-i18n';
import ActivityCalendarDayCell from '@/components/Groups/Activities/ActivityCalendarDayCell.vue';
import ActivityCalendarStatusLegend from '@/components/Groups/Activities/ActivityCalendarStatusLegend.vue';
import ActivityCalendarRunPreview from '@/components/Groups/Activities/ActivityCalendarRunPreview.vue';
import ActivityCalendarDayPicker from '@/components/Groups/Activities/ActivityCalendarDayPicker.vue';
import ActivityCalendarAgenda from '@/components/Groups/Activities/ActivityCalendarAgenda.vue';
import { useActivityCalendarPreview } from '@/composables/useActivityCalendarPreview';
import { useRunCalendarRange } from '@/composables/useRunCalendarRange';
import type { ActivityIndexItem, GroupQuickCreateShortcut } from '@/Types/ActivityCore';
import {
    addCalendarDays,
    buildMonthCalendarDays,
    buildCalendarWeeks,
    buildWeekCalendarDays,
    groupActivitiesByDisplayDate,
    startOfCalendarWeek,
    toDisplayDateKey,
    toLocalDateKey,
} from '@/utils/activityCalendar';
import { createDateTimeFormatter } from '@/utils/dateTimeFormat';
import { useTimeDisplayMode } from '@/composables/useTimeDisplayMode';

const props = defineProps<{
    groupSlug?: string
    activities: ActivityIndexItem[]
    initialDate?: string
    fourWeeks?: boolean
    finder?: boolean
    focusDate?: string | null
    selectedDateKey?: string | null
    canManageActivities?: boolean
    quickCreateShortcuts: GroupQuickCreateShortcut[]
    showGroupBadge?: boolean
    groupColors?: Record<number, string>
}>();

const emit = defineEmits<{
    updateSelectedDateKey: [value: string | null]
    rangeChange: [start: string, weeks?: 1 | 4]
    bookmarkChanged: []
}>();

const { t, locale } = useI18n();
const { displayTimeZone } = useTimeDisplayMode();
const preview = useActivityCalendarPreview();
const isCompact = useBreakpoints(breakpointsTailwind).smaller('xl');
const clock = props.fourWeeks ? useNow({ interval: 60_000 }) : null;
const todayKey = computed(() => toDisplayDateKey(clock?.value ?? new Date(), displayTimeZone.value));
const { start, end, agendaDateKey, agendaDate, expanded, selectDay: selectAgendaDay, changeRange, goToToday } =
    useRunCalendarRange(props, todayKey, isCompact, key => emit('updateSelectedDateKey', key));
// A specific search date can be beyond the current four weeks.
watch(() => props.focusDate, (day, previous) => {
    if (day) selectAgendaDay(day < todayKey.value ? todayKey.value : day);
    else if (previous) goToToday(todayKey.value);
}, { immediate: true });
const singleWeek = computed(() => props.finder && isCompact.value && !expanded.value);
const visibleStart = computed(() => singleWeek.value ? startOfCalendarWeek(agendaDate.value) : start.value);
const visibleEnd = computed(() => singleWeek.value ? addCalendarDays(visibleStart.value, 6) : end.value);
const visibleStartKey = computed(() => toLocalDateKey(visibleStart.value));
const previousIsPast = computed(() => props.finder && visibleStartKey.value <= todayKey.value);
watch([visibleStartKey, singleWeek], ([key, weekly]) => {
    if (props.finder) emit('rangeChange', key, weekly ? 1 : 4);
    else emit('rangeChange', key);
}, { immediate: true });

const dayLabels = computed(() => Array.from({ length: 7 }, (_, index) => {
    const date = new Date(2026, 0, 5 + index);
    return {
        short: createDateTimeFormatter(locale.value, { weekday: 'short' }).format(date),
        narrow: createDateTimeFormatter(locale.value, { weekday: 'narrow' }).format(date),
    };
}));

const monthLabel = computed(() => {
    const formatter = createDateTimeFormatter(locale.value, props.finder
        ? { day: 'numeric', month: 'short', year: 'numeric' }
        : { month: 'long', year: 'numeric' });
    return props.fourWeeks ? formatter.formatRange(visibleStart.value, visibleEnd.value) : formatter.format(start.value);
});
const compactMonthLabel = computed(() => {
    if (!props.fourWeeks) return createDateTimeFormatter(locale.value, { month: 'short', year: 'numeric' }).format(start.value);
    const month = createDateTimeFormatter(locale.value, { month: 'short' });
    return [...new Set([month.format(visibleStart.value), month.format(visibleEnd.value)])].join('–');
});
const yearLabel = computed(() => createDateTimeFormatter(locale.value, { year: 'numeric' }).formatRange(visibleStart.value, visibleEnd.value));
const activityMap = computed(() => groupActivitiesByDisplayDate(props.activities, displayTimeZone.value));
const calendarDays = computed(() => props.fourWeeks
    ? buildCalendarWeeks(activityMap.value, start.value, 4, todayKey.value)
    : buildMonthCalendarDays(activityMap.value, start.value, todayKey.value));
const pickerDays = computed(() => expanded.value
    ? calendarDays.value
    : buildWeekCalendarDays(activityMap.value, agendaDate.value, todayKey.value));
const selectedActivities = computed(() => activityMap.value[agendaDateKey.value] ?? []);
const personalBadges = computed(() => props.groupSlug || props.finder ? undefined : props.activities.flatMap(run => run.calendarBadge ?? []));
watch(calendarDays, preview.close);
watch(isCompact, preview.close);

const selectDay = (dayKey: string) => {
    emit('updateSelectedDateKey', props.selectedDateKey === dayKey ? null : dayKey);
};
</script>

<template>
    <section class="run-month-calendar min-w-0 space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-x-1 gap-y-2 sm:gap-4" :class="{ 'sm:flex-nowrap': !finder }">
            <slot name="header-actions" />
            <div class="ml-auto flex shrink-0 items-center gap-1 sm:gap-2">
                <UButton
                    color="neutral"
                    variant="ghost"
                    icon="i-lucide-chevron-left"
                    class="rounded-lg"
                    :disabled="previousIsPast"
                    :aria-label="t('groups.activities.calendar.previous')"
                    @click="changeRange(-1)"
                />
                <p class="text-center text-sm font-semibold text-highlighted sm:min-w-40 sm:text-lg" aria-live="polite" aria-atomic="true">
                    <span class="sm:hidden">{{ compactMonthLabel }}</span>
                    <span v-if="fourWeeks" class="block text-xs font-normal leading-tight text-muted sm:hidden">{{ yearLabel }}</span>
                    <span class="hidden sm:inline">{{ monthLabel }}</span>
                </p>
                <UButton
                    color="neutral"
                    variant="ghost"
                    icon="i-lucide-chevron-right"
                    class="rounded-lg"
                    :aria-label="t('groups.activities.calendar.next')"
                    @click="changeRange(1)"
                />
                <UButton
                    color="neutral"
                    variant="soft"
                    class="ml-1 rounded-lg sm:ml-2"
                    :label="t('groups.activities.mobile_calendar.today')"
                    @click="goToToday(toDisplayDateKey(new Date(), displayTimeZone))"
                />
            </div>
        </div>

        <slot v-if="$slots.notice" name="notice" />
        <template v-else-if="isCompact">
            <ActivityCalendarDayPicker :days="pickerDays" :selected-date-key="agendaDateKey"
                :expanded="expanded" :four-weeks="fourWeeks" @select="selectAgendaDay" @toggle="expanded = !expanded" />
            <ActivityCalendarAgenda :date-key="agendaDateKey" :activities="selectedActivities"
                :finder="finder" :group-slug="groupSlug" :can-manage-activities="canManageActivities" @bookmark-changed="emit('bookmarkChanged')" />
        </template>
        <div v-else class="grid auto-rows-max grid-cols-7 content-start">
            <div
                v-for="(label, index) in dayLabels"
                :key="index"
                class="border-b border-default/70 px-1 py-3 text-left text-xs font-semibold uppercase tracking-wide text-muted sm:px-2"
            >
                <span class="sm:hidden">{{ label.narrow }}</span>
                <span class="hidden sm:inline">{{ label.short }}</span>
            </div>
            <ActivityCalendarDayCell
                v-for="day in calendarDays"
                :key="day.key"
                :group-slug="groupSlug"
                :show-group-badge="finder || showGroupBadge"
                :day="day"
                :is-selected="selectedDateKey === day.key"
                :can-manage-activities="canManageActivities"
                :quick-create-shortcuts="quickCreateShortcuts"
                :group-colors="groupColors"
                expand-selected
                @select="selectDay"
                @preview="preview.show"
                @leave-preview="preview.scheduleClose"
                @close-preview="preview.close"
            />
        </div>

        <ActivityCalendarStatusLegend v-if="!finder || activities.length" :dots="isCompact" :personal-badges="personalBadges"
            :visible-statuses="finder ? activities.map(run => run.status) : undefined" />
        <ActivityCalendarRunPreview
            v-if="!isCompact && preview.activity.value && preview.reference.value"
            :key="preview.activity.value.id"
            :activity="preview.activity.value"
            :reference="preview.reference.value"
            :open="preview.open.value"
            :focus-content="preview.focusContent.value"
            @keep-open="preview.keepOpen"
            @leave="preview.scheduleClose"
            @close="preview.close"
        />
    </section>
</template>

<style scoped>
.run-month-calendar {
    --ui-primary: var(--color-brand-700);
    --ui-brand: var(--color-brand-700);
}

.dark .run-month-calendar {
    --ui-primary: var(--color-brand-400);
    --ui-brand: var(--color-brand-400);
}
</style>
