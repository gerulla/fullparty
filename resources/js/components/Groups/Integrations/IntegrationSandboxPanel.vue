<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'
import { getActivityStatusMeta } from '@/utils/activityStatusMeta'
import type { IntegrationMockRun, SandboxActivityOption } from '@/Types/GroupIntegration'

const props = defineProps<{
    runs: IntegrationMockRun[]
    activities: SandboxActivityOption[]
    states: Record<string, string>
    busy: boolean
}>()
const emit = defineEmits<{ add: [activity: string, status: string]; remove: [id: number] }>()
const { t } = useI18n()
const l = (key: string) => t('group_api_settings.' + key)
const { formatDateTime, timeDisplayLabel } = useDateTimeFormat()
const activity = ref<string>()
const status = ref('scheduled')
const search = ref('')
const states = computed(() => Object.entries(props.states).map(([value, label]) => ({ value, label })))
const images = computed(() => new Map(props.activities.map(option => [option.value, option.image_url])))
const visibleRuns = computed(() => {
    const query = search.value.trim().toLocaleLowerCase()
    return props.runs.filter(run => run.title.toLocaleLowerCase().includes(query))
})
const counters = [
    { key: 'applications', icon: 'i-lucide-files' },
    { key: 'assigned', icon: 'i-lucide-user-round-check' },
    { key: 'fill_ins', icon: 'i-lucide-user-round-plus' },
    { key: 'bench', icon: 'i-lucide-armchair' },
] as const
</script>

<template>
    <div class="@container/sandbox min-w-0 space-y-5">
        <form class="space-y-4 rounded-xl border border-default bg-elevation-1 p-4 dark:bg-elevation-3"
            @submit.prevent="activity && !busy && emit('add', activity, status)">
            <div class="flex items-start gap-3">
                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-brand-100 text-brand-700 dark:bg-brand-400/15 dark:text-brand-300">
                    <UIcon name="i-lucide-flask-conical" class="size-4.5" />
                </span>
                <div>
                    <h3 class="font-semibold text-highlighted">{{ l('add_mock') }}</h3>
                    <p class="mt-1 text-sm leading-5 text-muted">{{ l('sandbox_help') }}</p>
                </div>
            </div>
            <div class="grid items-end gap-3 @lg/sandbox:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] @2xl/sandbox:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_auto]">
                <UFormField :label="l('mock_activity')" class="min-w-0">
                    <USelectMenu v-model="activity" :items="activities" value-key="value" :filter-fields="['label', 'value']"
                        :placeholder="l('search_activities')" :search-input="{ placeholder: l('search_activities') }" virtualize class="w-full" />
                </UFormField>
                <UFormField :label="l('mock_status')" class="min-w-0">
                    <USelect v-model="status" :items="states" class="w-full" />
                </UFormField>
                <UButton type="submit" class="justify-center @lg/sandbox:col-span-2 @2xl/sandbox:col-span-1"
                    icon="i-lucide-plus" :disabled="busy || !activity" :label="l('add_mock')" />
            </div>
        </form>

        <section>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h3 class="flex items-center gap-2 font-semibold text-highlighted">
                    {{ l('mock_runs') }} <UBadge color="neutral" variant="subtle" class="rounded-full tabular-nums">{{ runs.length }}</UBadge>
                </h3>
                <UInput v-if="runs.length" v-model="search" type="search" icon="i-lucide-search" class="w-full @md/sandbox:w-56"
                    :aria-label="l('search_mock')" :placeholder="l('search_mock')" />
            </div>
            <ul v-if="visibleRuns.length" class="space-y-2.5">
                <li v-for="run in visibleRuns" :key="run.id" class="rounded-xl border border-default bg-elevation-1 dark:bg-elevation-3">
                    <div class="flex items-start gap-3 px-3 py-3 @md/sandbox:px-4">
                        <div class="grid size-11 shrink-0 place-items-center overflow-hidden rounded-lg bg-elevated text-muted @md/sandbox:h-12 @md/sandbox:w-20">
                            <img v-if="images.get(run.activity_slug)" :src="images.get(run.activity_slug)!" alt="" loading="lazy" class="size-full object-cover" />
                            <UIcon v-else name="i-lucide-swords" class="size-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-col items-start gap-1 @md/sandbox:flex-row @md/sandbox:items-baseline @md/sandbox:justify-between @md/sandbox:gap-3">
                                <h4 class="text-sm font-semibold wrap-anywhere text-highlighted @md/sandbox:text-base">{{ run.title }}</h4>
                                <UBadge :color="getActivityStatusMeta(run.status).color" size="sm" variant="subtle" class="shrink-0 rounded-full">{{ props.states[run.status] }}</UBadge>
                            </div>
                            <time :datetime="run.starts_at" class="mt-1 flex items-center gap-1.5 text-xs text-muted">
                                <UIcon name="i-lucide-calendar-days" class="size-3.5 shrink-0" />{{ formatDateTime(run.starts_at) }} {{ timeDisplayLabel }}
                            </time>
                        </div>
                        <UButton variant="ghost" color="neutral" icon="i-lucide-trash-2" class="shrink-0 hover:text-error"
                            :aria-label="l('remove_mock') + ' · ' + run.title" :title="l('remove_mock')" :disabled="busy" @click="emit('remove', run.id)" />
                    </div>
                    <dl class="grid grid-cols-2 gap-x-3 gap-y-2 border-t border-default px-3 py-2.5 @md/sandbox:grid-cols-4 @md/sandbox:px-4">
                        <div v-for="counter in counters" :key="counter.key" class="flex items-center gap-1.5 text-xs">
                            <dt class="flex min-w-0 items-center gap-1.5 text-muted">
                                <UIcon :name="counter.icon" class="size-3.5 shrink-0" />{{ l('counts.' + counter.key) }}
                            </dt>
                            <dd class="font-semibold text-highlighted tabular-nums">{{ run.counts[counter.key] }}</dd>
                        </div>
                    </dl>
                </li>
            </ul>
            <p v-else class="rounded-xl border border-dashed border-default px-4 py-6 text-center text-sm text-muted">
                {{ l(runs.length ? 'no_matching_runs' : 'no_mock_runs') }}
            </p>
        </section>
    </div>
</template>
