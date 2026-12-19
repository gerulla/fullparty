<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import { useI18n } from 'vue-i18n'
import AdminPageHeader from '@/components/Admin/AdminPageHeader.vue'
import type { EventList } from '@/Types/SiteEvent'

defineProps<{ events: EventList }>()
const { t, locale } = useI18n()
function date(value: string) {
    return new Date(value).toLocaleDateString(locale.value, { dateStyle: 'medium', timeZone: 'UTC' })
}
</script>

<template>
    <Head :title="t('navigation.admin_panel.events')" />
    <div class="space-y-6">
        <AdminPageHeader :title="t('navigation.admin_panel.events')" :subtitle="t('site_events.intro')">
            <UButton :to="route('admin.events.create')" icon="i-lucide-plus" :label="t('site_events.create')" />
        </AdminPageHeader>
        <div class="admin-panel divide-y divide-default overflow-hidden">
            <div v-if="!events.data.length" class="grid justify-items-center gap-3 p-10 text-center text-muted">
                <UIcon name="i-lucide-calendar-days" class="size-8" />
                <p>{{ t('site_events.empty') }}</p>
            </div>
            <Link v-for="row in events.data" :key="row.id" :href="route('admin.events.edit', { siteEvent: row.id })"
                class="flex items-center gap-3 p-4 transition-colors hover:bg-elevated focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary sm:gap-4 sm:px-5">
                <span class="admin-inset hidden size-10 shrink-0 place-items-center sm:grid">
                    <UIcon name="i-lucide-calendar-days" class="size-5 text-primary" />
                </span>
                <span class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-4 gap-y-1">
                    <span class="min-w-0 wrap-anywhere">
                        <span class="block font-semibold">{{ row.title }}</span>
                        <span class="text-sm text-muted">/events/{{ row.slug }}</span>
                    </span>
                    <span v-if="row.starts_at && row.ends_at" class="text-sm text-muted">{{ date(row.starts_at) }} – {{ date(row.ends_at) }}</span>
                </span>
                <UBadge v-if="row.published && !row.page_ready" color="warning" variant="subtle">{{ t('site_events.unavailable') }}</UBadge>
                <UBadge v-else :color="row.published ? 'success' : 'neutral'" variant="subtle">{{ t(row.published ? 'site_events.published' : 'site_events.draft') }}</UBadge>
                <UIcon name="i-lucide-chevron-right" class="hidden size-4 shrink-0 text-muted sm:block" />
            </Link>
        </div>
        <UPagination v-if="events.total > events.per_page" :page="events.current_page" :total="events.total" :items-per-page="events.per_page" @update:page="router.get(route('admin.events.index'), { page: $event })" />
    </div>
</template>
