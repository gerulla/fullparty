<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { getLocalTimeZone } from '@internationalized/date'
import axios from 'axios'
import { route } from 'ziggy-js'
import ActivityMonthCalendar from '@/components/Groups/Activities/ActivityMonthCalendar.vue'
import RunSearchFilters from '@/components/Runs/RunSearchFilters.vue'
import { useTimeDisplayMode } from '@/composables/useTimeDisplayMode'
import type { ActivityIndexItem } from '@/Types/ActivityCore'
import type { RunDiscoveryLookups, RunSearchFilters as Filters, RunSearchState } from '@/Types/RunDiscovery'
import { runSearchParams } from '@/utils/runBrowseSearch'

const props = defineProps<{
    search: RunSearchState
    searching: boolean
    timezone: string
    lookups: RunDiscoveryLookups
}>()
const emit = defineEmits<{ apply: [filters: Filters]; clear: [] }>()
const { t } = useI18n()
const { displayTimeZone } = useTimeDisplayMode()
const selectedDay = ref<string | null>(null)
const start = ref('')
const weeks = ref<1 | 4>(4)
const range = computed(() => ({ start: start.value, weeks: weeks.value, timezone: displayTimeZone.value ?? getLocalTimeZone() }))
const activities = shallowRef<ActivityIndexItem[]>([])
const loading = ref(true)
const failed = ref(false)
const refresh = ref(0)

function showRange(monday: string, visibleWeeks: 1 | 4 = 4) {
    start.value = monday
    weeks.value = visibleWeeks
}

// Wait for the calendar to settle on its visible dates before issuing a single request.
watch([range, () => props.search, () => props.timezone, refresh], async ([calendar, search, timezone], _, onCleanup) => {
    if (!calendar.start) return
    const request = new AbortController()
    onCleanup(() => request.abort())
    loading.value = true
    failed.value = false
    activities.value = []
    try {
        const { data } = await axios.get<{ activities: ActivityIndexItem[] }>(route('dashboard.runs.calendar'), {
            params: runSearchParams(search, timezone, 1, calendar),
            signal: request.signal,
        })
        if (!request.signal.aborted) activities.value = data.activities
    } catch {
        if (!request.signal.aborted) failed.value = true
    } finally {
        if (!request.signal.aborted) loading.value = false
    }
}, { flush: 'post' })
</script>

<template>
    <RunSearchFilters :search="search" :timezone="timezone" :lookups="lookups" :calendar="range" @apply="emit('apply', $event)" />
    <ActivityMonthCalendar finder four-weeks :activities="activities" :quick-create-shortcuts="[]" :focus-date="search.dates.from"
        :selected-date-key="selectedDay" :aria-busy="loading"
        @range-change="showRange" @update-selected-date-key="selectedDay = $event" @bookmark-changed="refresh++">
        <template #header-actions>
            <div class="flex items-center gap-3">
                <h2 class="text-xl font-semibold text-highlighted sm:text-2xl" aria-live="polite">
                    {{ loading ? t('runs.browse.loading') : failed ? t('runs.search.calendar') : t('runs.search.results', activities.length) }}
                </h2>
                <UButton v-if="searching" color="neutral" variant="ghost" icon="i-lucide-arrow-left" class="hidden rounded-full md:inline-flex"
                    :label="t('runs.search.back_to_browse')" @click="emit('clear')" />
            </div>
        </template>
        <template v-if="loading || failed" #notice>
            <div v-if="loading" class="grid grid-cols-7 gap-1 xl:gap-3" role="status" :aria-label="t('general.loading')">
                <USkeleton v-for="day in 7" :key="'label-' + day" class="mb-2 h-4 w-1/2 justify-self-center rounded motion-reduce:animate-none xl:justify-self-start" />
                <USkeleton v-for="day in weeks * 7" :key="day" class="h-16 rounded-lg motion-reduce:animate-none xl:h-32" />
                <USkeleton class="col-span-full mt-4 h-40 rounded-xl motion-reduce:animate-none xl:hidden" />
            </div>
            <UAlert v-else color="error" variant="soft" icon="i-lucide-circle-alert" class="rounded-2xl"
                :title="t('runs.search.failed')" :actions="[{ label: t('runs.search.retry'), onClick: () => refresh++, color: 'error', variant: 'outline' }]" />
        </template>
    </ActivityMonthCalendar>
</template>
