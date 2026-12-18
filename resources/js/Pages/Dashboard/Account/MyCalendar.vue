<script setup lang="ts">
import axios from 'axios'
import { computed, onBeforeUnmount, ref, shallowRef, unref } from 'vue'
import { Head, usePage, useRemember } from '@inertiajs/vue3'
import { breakpointsTailwind, useBreakpoints } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import V2Layout from '@/Layouts/V2Layout.vue'
import RunCalendar from '@/components/Runs/RunCalendar.vue'
import PersonalCalendarFilters from '@/components/Runs/PersonalCalendarFilters.vue'
import type { ActivityIndexItem } from '@/Types/ActivityCore'
import { emptyCalendarFilters, filterPersonalCalendar } from '@/utils/personalCalendarFilters'
import { personalCalendarBadge } from '@/utils/activityStatusMeta'
import { getLocalTimeZone, parseDate } from '@internationalized/date'
import { useTimeDisplayMode } from '@/composables/useTimeDisplayMode'

defineOptions({ layout: V2Layout })
const props = defineProps<{ range_start: string; activities: ActivityIndexItem[] }>()
const { t } = useI18n()
const page = usePage<{ auth: { user: { id: number } } }>()
const query = new URLSearchParams(page.url.split('?')[1])
const initialDate = query.has('start') || query.has('month') ? props.range_start : undefined
const activities = shallowRef(props.activities)
const selectedStart = ref(props.range_start)
const loadedStart = ref(props.range_start)
const { displayTimeZone } = useTimeDisplayMode()
const visibleRuns = computed(() => {
    const zone = displayTimeZone.value ?? getLocalTimeZone()
    const firstDay = parseDate(loadedStart.value)
    const start = firstDay.toDate(zone).getTime()
    const end = firstDay.add({ weeks: 4 }).toDate(zone).getTime()
    return activities.value.filter(run => {
        if (!run.starts_at) return false
        const time = Date.parse(run.starts_at)
        return time >= start && time < end
    })
})
const filters = unref(useRemember(emptyCalendarFilters(), 'my-calendar.sidebar'))
const compact = useBreakpoints(breakpointsTailwind).smaller('xl')
const activeCount = computed(() => filters.statuses.length + filters.activityTypes.length + filters.groups.length + Number(filters.hostedByMe))
const filteredRuns = computed(() => {
    const viewerId = page.props.auth.user.id
    return filterPersonalCalendar(visibleRuns.value, filters, viewerId).map(run => ({
        ...run, calendarBadge: personalCalendarBadge(run, viewerId),
    }))
})
const loading = ref(false)
const failed = ref(false)
let request: AbortController | undefined

async function load(start: string, refresh = false) {
    if (!refresh && request && selectedStart.value === start) return
    selectedStart.value = start
    request?.abort()
    request = undefined
    failed.value = false
    loading.value = start !== loadedStart.value
    if (!loading.value && !refresh) return

    const controller = new AbortController()
    request = controller
    try {
        const { data } = await axios.get<{ activities: ActivityIndexItem[] }>(route('account.runs.index'), {
            params: { start }, headers: { Accept: 'application/json' }, signal: controller.signal,
        })
        if (controller.signal.aborted) return
        activities.value = data.activities
        loadedStart.value = start
    } catch {
        if (!controller.signal.aborted) failed.value = true
    } finally {
        if (request === controller) {
            request = undefined
            loading.value = false
        }
    }
}

onBeforeUnmount(() => request?.abort())
</script>

<template>
    <Head :title="t('navigation.sidebar.my_runs')" />
    <h1 class="sr-only">{{ t('navigation.sidebar.my_runs') }}</h1>
    <div class="grid min-w-0 gap-4 xl:grid-cols-[13rem_minmax(0,1fr)] xl:gap-6 2xl:grid-cols-[15rem_minmax(0,1fr)]">
        <aside v-if="!compact" :aria-label="t('runs.search.filters')" class="hidden min-w-0 self-start rounded-xl shadow-sm xl:block">
            <PersonalCalendarFilters :runs="visibleRuns" :filters="filters" :active-count="activeCount" @change="Object.assign(filters, $event)" />
        </aside>
        <RunCalendar four-weeks :activities="filteredRuns" :initial-date="initialDate" @range-change="load" @bookmark-changed="load(selectedStart, true)">
            <template v-if="compact" #search-actions>
                <UPopover :content="{ align: 'start', collisionPadding: 12, 'aria-label': t('runs.search.filters') }"
                    :ui="{ content: 'w-80 max-w-[calc(100vw-1.5rem)] max-h-(--reka-popover-content-available-height) overflow-y-auto overscroll-contain rounded-xl shadow-lg' }">
                    <template #default="{ open }">
                        <UButton icon="i-lucide-list-filter" :color="activeCount || open ? 'primary' : 'neutral'"
                            :variant="activeCount || open ? 'soft' : 'ghost'"
                            class="relative size-10 shrink-0 justify-center rounded-lg p-0 sm:h-8 sm:w-auto sm:gap-2 sm:px-2.5">
                            <span class="sr-only sm:not-sr-only">{{ t('runs.search.filters') }}</span>
                            <span v-if="activeCount" class="absolute end-0 top-0 min-w-4 rounded-full bg-primary px-1 text-center text-[10px] font-semibold leading-4 text-inverted sm:static">{{ activeCount }}</span>
                        </UButton>
                    </template>
                    <template #content="{ close }">
                        <PersonalCalendarFilters :runs="visibleRuns" :filters="filters" :active-count="activeCount" @change="Object.assign(filters, $event)">
                            <template #header-action>
                                <UButton icon="i-lucide-x" color="neutral" variant="ghost" class="rounded-lg"
                                    :aria-label="t('general.close')" @click="close()" />
                            </template>
                        </PersonalCalendarFilters>
                    </template>
                </UPopover>
            </template>
            <template v-if="loading || failed" #notice>
                <div v-if="loading" class="space-y-3" role="status" :aria-label="t('general.loading')">
                    <USkeleton v-for="row in 4" :key="row" class="h-14 rounded-lg motion-reduce:animate-none" />
                </div>
                <div v-else class="flex items-center justify-center gap-3 py-10" role="alert">
                    <span>{{ t('my_runs.load_error') }}</span>
                    <UButton color="neutral" variant="soft" class="rounded-lg" icon="i-lucide-refresh-cw"
                        :label="t('general.try_again')" @click="load(selectedStart, true)" />
                </div>
            </template>
        </RunCalendar>
    </div>
</template>
