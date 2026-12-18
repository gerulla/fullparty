<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import { route } from 'ziggy-js'
import { useI18n } from 'vue-i18n'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'
import { localizedValue } from '@/utils/localizedValue'
import { getActivityStatusMeta } from '@/utils/activityStatusMeta'
import type { ProfileRunPage } from '@/Types/Profile'

const props = defineProps<{ userId: number; initial?: ProfileRunPage }>()
const { t, locale } = useI18n()
const { formatDateTime, formatTimeWithMode, toDateTimeInput } = useDateTimeFormat()
const runs = ref<ProfileRunPage['data']>([])
const next = ref<ProfileRunPage['next_cursor']>(null)
const busy = ref(false)
const failed = ref(false)
let request: AbortController | null = null
type HistoryItem =
    | { kind: 'day'; date: string; title: string }
    | { kind: 'run'; run: ProfileRunPage['data'][number]; activityName: string; latest: boolean }

const timelineItems = computed(() => {
    const items: HistoryItem[] = []
    let previousDay = ''
    for (const run of runs.value) {
        const day = toDateTimeInput(run.starts_at).slice(0, 10)
        if (day !== previousDay) {
            items.push({ kind: 'day', date: day, title: formatDateTime(run.starts_at, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) })
            previousDay = day
        }
        items.push({ kind: 'run', run, activityName: localizedValue(run.activity, locale.value), latest: run.id === runs.value[0].id })
    }
    return items
})
watch(() => props.initial, page => {
    request?.abort()
    busy.value = false
    failed.value = false
    runs.value = page?.data ?? []
    next.value = page?.next_cursor ?? null
}, { immediate: true })
onBeforeUnmount(() => request?.abort())

async function loadMore() {
    if (busy.value || !next.value) return
    const controller = new AbortController()
    request = controller
    busy.value = true
    failed.value = false
    try {
        const { data } = await axios.get<ProfileRunPage>(route('profile.runs', { user: props.userId }), { params: next.value, signal: controller.signal })
        if (!controller.signal.aborted) {
            runs.value.push(...data.data)
            next.value = data.next_cursor
        }
    } catch {
        if (!controller.signal.aborted) failed.value = true
    } finally {
        if (request === controller) busy.value = false
    }
}
</script>

<template>
    <section>
        <h2 class="mb-3 text-xl font-semibold tracking-tight text-highlighted">{{ t('profile.history') }}</h2>
        <USkeleton v-if="!initial" class="h-24 w-full rounded-xl" />
        <p v-else-if="!runs.length" class="rounded-xl bg-elevation-1 p-5 text-sm text-muted shadow-sm dark:bg-elevation-3">{{ t('profile.no_runs') }}</p>
        <UTimeline v-else :items="timelineItems" :aria-busy="busy" class="gap-0" :ui="{
            item: 'min-w-0 gap-2 sm:gap-3',
            container: 'history-rail w-7 shrink-0 gap-0 text-brand-300 dark:text-brand-400/50',
            indicator: 'row-start-2 size-6 bg-transparent',
            separator: 'row-start-3 h-full w-px bg-current',
            wrapper: 'mt-0 min-w-0 flex-1 pb-0',
        }">
            <template #indicator="{ item }">
                <span v-if="item.kind === 'day'" aria-hidden="true" class="grid size-6 place-items-center rounded-full bg-brand-100 text-brand-700 dark:bg-brand-400/20 dark:text-brand-200">
                    <UIcon name="i-lucide-calendar-days" class="size-3.5" />
                </span>
                <span v-else aria-hidden="true" class="rounded-full" :class="item.latest
                    ? 'size-2.5 bg-brand-600 ring-4 ring-brand-100 dark:bg-brand-300 dark:ring-brand-400/20'
                    : 'size-2 bg-elevation-2 ring-2 ring-brand-400 dark:bg-elevation-1'" />
            </template>
            <template #wrapper="{ item }">
                <h3 v-if="item.kind === 'day'" class="flex min-h-11 items-center text-sm font-semibold text-highlighted">
                    <time :datetime="item.date">{{ item.title }}</time>
                </h3>
                <component :is="item.run.url ? Link : 'div'" v-else :href="item.run.url ?? undefined" :class="{ 'group/run': item.run.url }"
                    class="history-row flex flex-col gap-1 rounded-xl py-1 focus-visible:outline-2 focus-visible:outline-brand-400 sm:grid sm:grid-cols-[5rem_minmax(0,1fr)] sm:items-center sm:gap-3">
                    <time :datetime="item.run.starts_at" class="text-xs/6 whitespace-nowrap text-muted tabular-nums sm:text-sm">{{ formatTimeWithMode(item.run.starts_at) }}</time>
                    <div class="history-card rounded-xl px-3 py-2.5 shadow-sm transition group-hover/run:shadow-md sm:px-4"
                        :class="item.latest ? 'bg-brand-100/75 group-hover/run:bg-brand-100 dark:bg-brand-400/16 dark:group-hover/run:bg-brand-400/22' : 'bg-elevation-1 group-hover/run:bg-white dark:bg-elevation-3 dark:group-hover/run:bg-elevation-4'">
                        <div class="grid h-12 w-full place-items-center overflow-hidden rounded-lg bg-elevation-4 [grid-area:image] sm:h-14">
                            <img v-if="item.run.image" :src="item.run.image" alt="" loading="lazy" class="size-full object-cover" /><UIcon v-else name="i-lucide-swords" class="text-muted" />
                        </div>
                        <div class="min-w-0 [grid-area:activity]">
                            <p class="text-sm leading-tight font-semibold wrap-anywhere text-highlighted sm:text-base">{{ item.activityName || item.run.title || t('dashboard.character_panel.next_run.unknown_activity') }}</p>
                            <p v-if="item.activityName && item.run.title && item.run.title !== item.activityName" class="mt-1 text-xs leading-snug wrap-anywhere text-muted sm:text-sm">{{ item.run.title }}</p>
                        </div>
                        <p class="flex min-w-0 items-center gap-1.5 text-xs wrap-anywhere text-muted [grid-area:organizer] sm:text-sm"><UIcon name="i-lucide-users" class="size-4 shrink-0" />{{ item.run.group }}</p>
                        <UBadge class="max-w-full justify-self-end rounded-full px-2.5 py-1 [grid-area:status]" :color="getActivityStatusMeta(item.run.status).color" variant="soft">
                            <span class="text-xs font-semibold text-[color-mix(in_srgb,currentColor_45%,var(--ui-text-highlighted))] dark:text-inherit">{{ t('groups.activities.statuses.' + item.run.status) }}</span>
                        </UBadge>
                    </div>
                </component>
            </template>
        </UTimeline>
        <div v-if="next" class="mt-4 text-center">
            <p v-if="failed" role="alert" class="mb-2 text-sm text-error">{{ t('profile.history_error') }}</p>
            <UButton color="neutral" variant="outline" class="rounded-lg" :label="t(failed ? 'general.try_again' : 'applications.load_more')" :loading="busy" @click="loadMore" />
        </div>
    </section>
</template>

<style scoped>
:deep(.history-rail) {
    display: grid;
    grid-template-rows: 1fr auto 1fr;
    justify-items: center;
}
:deep(.history-rail)::before {
    content: '';
    width: 1px;
    height: 100%;
    background: currentColor;
}
:deep([data-slot="item"]:first-child > .history-rail)::before { visibility: hidden; }
@media (width < 40rem) {
    :deep([data-slot="item"]:has(.history-row) > .history-rail) {
        grid-template-rows: .25rem auto 1fr;
    }
}
.history-card {
    display: grid;
    grid-template-columns: 4rem minmax(0, 1fr) auto;
    grid-template-areas: "image activity activity" "organizer organizer status";
    align-items: center;
    gap: .5rem .75rem;
}
@media (min-width: 40rem) {
    .history-card {
        grid-template-columns: clamp(4rem, 7vw, 6rem) minmax(0, 2.5fr) minmax(0, 1.4fr) minmax(5rem, .8fr);
        grid-template-areas: "image activity organizer status";
        column-gap: 1rem;
    }
}
</style>
