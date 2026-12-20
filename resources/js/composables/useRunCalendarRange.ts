import { computed, toRefs, unref, watch, type Ref } from 'vue'
import { useRemember } from '@inertiajs/vue3'
import { addCalendarDays, createDateFromLocalKey, createMonthStart, startOfCalendarWeek, toLocalDateKey } from '@/utils/activityCalendar'

export function useRunCalendarRange(
    options: { fourWeeks?: boolean; finder?: boolean; groupSlug?: string; initialDate?: string; selectedDateKey?: string | null },
    today: Readonly<Ref<string>>,
    compact: Readonly<Ref<boolean>>,
    select: (key: string | null) => void,
) {
    const startFor = options.fourWeeks ? startOfCalendarWeek : createMonthStart
    const initialDay = options.initialDate ?? today.value
    const historyKey = options.finder ? 'run-finder.four-week-range'
        : options.fourWeeks ? 'my-calendar.four-week-range' : `group-calendar.${options.groupSlug}.range`
    const state = unref(useRemember({
        monthKey: toLocalDateKey(startFor(createDateFromLocalKey(initialDay))),
        agendaDateKey: options.selectedDateKey ?? initialDay,
        monthExpanded: Boolean(options.finder),
    }, historyKey))
    // Group pages already store these fields in Inertia history.
    const { monthKey: startKey, agendaDateKey, monthExpanded: expanded } = toRefs(state)
    const start = computed(() => createDateFromLocalKey(startKey.value))
    const end = computed(() => options.fourWeeks ? addCalendarDays(start.value, 27) : start.value)
    const agendaDate = computed(() => createDateFromLocalKey(agendaDateKey.value))
    const contains = (key: string) => options.fourWeeks
        ? key >= startKey.value && key <= toLocalDateKey(end.value)
        : key.slice(0, 7) === startKey.value.slice(0, 7)

    function selectDay(key: string) {
        if (!contains(key)) startKey.value = toLocalDateKey(startFor(createDateFromLocalKey(key)))
        agendaDateKey.value = key
        select(key)
    }

    function goToToday(day: string) {
        startKey.value = toLocalDateKey(startFor(createDateFromLocalKey(day)))
        selectDay(day)
    }

    function changeRange(direction: number) {
        if (compact.value && !expanded.value) {
            const key = toLocalDateKey(addCalendarDays(agendaDate.value, direction * 7))
            if (options.fourWeeks && !contains(key)) startKey.value = toLocalDateKey(addCalendarDays(start.value, direction * 28))
            selectDay(key)
            return
        }

        if (options.fourWeeks) {
            const anchor = contains(agendaDateKey.value) ? agendaDate.value : start.value
            startKey.value = toLocalDateKey(addCalendarDays(start.value, direction * 28))
            agendaDateKey.value = toLocalDateKey(addCalendarDays(anchor, direction * 28))
        } else {
            startKey.value = toLocalDateKey(new Date(start.value.getFullYear(), start.value.getMonth() + direction, 1))
            if (compact.value) {
                const lastDay = new Date(start.value.getFullYear(), start.value.getMonth() + 1, 0).getDate()
                agendaDateKey.value = toLocalDateKey(addCalendarDays(start.value, Math.min(agendaDate.value.getDate(), lastDay) - 1))
            }
        }
        select(compact.value ? agendaDateKey.value : null)
    }

    watch(today, (day, previous) => {
        if (options.fourWeeks && startKey.value === toLocalDateKey(startOfCalendarWeek(createDateFromLocalKey(previous)))) {
            startKey.value = toLocalDateKey(startOfCalendarWeek(createDateFromLocalKey(day)))
        }
        if (agendaDateKey.value === previous || (options.fourWeeks && !contains(agendaDateKey.value))) {
            if (compact.value) selectDay(day)
            else agendaDateKey.value = day
        }
    })
    watch(compact, enabled => {
        if (!enabled) return
        const key = options.selectedDateKey ?? agendaDateKey.value
        const keepSelection = contains(key) || Boolean(!options.fourWeeks && options.selectedDateKey)
        selectDay(keepSelection ? key : startKey.value)
    })
    return { startKey, start, end, agendaDateKey, agendaDate, expanded, selectDay, changeRange, goToToday }
}
