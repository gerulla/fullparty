<script setup lang="ts">
import { Head, InfiniteScroll, Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import V2Layout from '@/Layouts/V2Layout.vue'
import PersonalReportCard from '@/components/Shared/Reports/PersonalReportCard.vue'
import type { PersonalReport } from '@/Types/Reports'

defineOptions({ layout: V2Layout })
defineProps<{ reports: { data: PersonalReport[] }; view: 'pending' | 'resolved' }>()
const tabs = ['pending', 'resolved'] as const
const { t } = useI18n()
</script>

<template>
    <Head :title="t('reports.mine.title')" />
    <div class="mx-auto w-full max-w-4xl space-y-6 dark:[--ui-primary:var(--color-brand-400)]">
        <header>
            <h1 class="text-2xl font-semibold tracking-tight text-highlighted sm:text-3xl">{{ t('reports.mine.title') }}</h1>
            <p class="mt-2 text-sm/6 text-muted">{{ t('reports.mine.description') }}</p>
        </header>
        <nav class="inline-flex gap-1 rounded-xl bg-elevation-3 p-1 dark:bg-elevation-3" :aria-label="t('reports.mine.title')">
            <Link v-for="tab in tabs" :key="tab" :href="route('reports.index', tab === 'resolved' ? { view: tab } : {})" :reset="['reports']"
                :aria-current="tab === view ? 'page' : undefined" class="rounded-lg px-4 py-2 text-sm font-semibold focus-visible:outline-primary"
                :class="tab === view ? 'bg-elevation-1 text-highlighted shadow-sm dark:bg-elevation-5' : 'text-muted hover:text-default'">
                {{ t('reports.mine.' + tab) }}
            </Link>
        </nav>
        <InfiniteScroll v-if="reports.data.length" :key="view" data="reports" manual only-next preserve-url>
            <ul class="grid gap-3">
                <li v-for="report in reports.data" :key="report.id"><PersonalReportCard :report="report" /></li>
            </ul>
            <template #next="{ loading, hasMore, fetch }">
                <div v-if="hasMore || loading" class="mt-5 flex justify-center">
                    <UButton color="neutral" variant="outline" icon="i-lucide-chevron-down" class="rounded-lg" :loading="loading"
                        :label="t('reports.mine.load_more')" @click="fetch()" />
                </div>
            </template>
        </InfiniteScroll>
        <section v-else class="rounded-xl bg-elevation-1 px-6 py-12 text-center ring-1 ring-default dark:bg-elevation-3">
            <UIcon :name="view === 'pending' ? 'i-lucide-inbox' : 'i-lucide-archive'" class="size-7 text-muted" />
            <h2 class="mt-3 font-semibold text-highlighted">{{ t('reports.mine.empty_' + view) }}</h2>
        </section>
    </div>
</template>
