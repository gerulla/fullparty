<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import drsHeader from '@/assets/content/drs.webp'
import forkedTowerHeader from '@/assets/content/forked-tower.webp'
import type { GroupNavigationContext } from '@/Types/GroupNavigation'
import type { DrsWorkspaceData } from '@/Types/Bozja'
import type { ForkedTowerWorkspaceData, GroupContentSummary } from '@/Types/GroupContent'

const props = defineProps<{
    group: GroupNavigationContext
    content_summary: GroupContentSummary
    drs: DrsWorkspaceData | null
    forkedtower: ForkedTowerWorkspaceData | null
}>()
const DrsHolsterWorkspace = defineAsyncComponent(() => import('@/components/Groups/Content/DrsHolsterWorkspace.vue'))
const ForkedTowerWorkspace = defineAsyncComponent(() => import('@/components/Groups/Content/ForkedTowerWorkspace.vue'))
const { t, locale } = useI18n()
const title = computed(() => t(props.forkedtower ? 'groups.index.content.overview.forked_tower_title' : 'groups.dashboard.navigation.content_customization'))
const cards = computed(() => [
    {
        key: 'drs',
        header: drsHeader,
        title: t('groups.index.content.delubrum_reginae_savage.title'),
        description: t('groups.index.content.overview.drs_description'),
        action: t('groups.index.content.overview.open_holsters'),
        count: t('groups.index.content.overview.holster_count', props.content_summary.holsters.total),
        active: props.content_summary.holsters.active,
        href: route('groups.dashboard.content.index', { group: props.group.slug, locale: locale.value, type: 'drs' }, false),
    },
    {
        key: 'forked_tower',
        header: forkedTowerHeader,
        title: t('groups.index.content.overview.forked_tower_title'),
        description: t('groups.index.content.overview.forked_tower_description'),
        action: t('groups.index.content.overview.open_compositions'),
        count: t('groups.index.content.overview.composition_count', props.content_summary.compositions.total),
        active: props.content_summary.compositions.active,
        href: route('groups.dashboard.content.index', { group: props.group.slug, locale: locale.value, type: 'forkedtower' }, false),
    },
])
</script>

<template>
    <Head :title="title" />
    <div class="w-full">
        <h1 class="sr-only">{{ title }}</h1>
        <DrsHolsterWorkspace v-if="drs" :key="group.slug" :group-slug="group.slug" :initial-data="drs" />
        <ForkedTowerWorkspace v-else-if="forkedtower" :key="group.slug" :group-slug="group.slug" :phantom-jobs="forkedtower.phantom_jobs" />
        <div v-else class="grid max-w-6xl gap-5 md:mx-auto md:grid-cols-2">
            <UCard v-for="card in cards" :key="card.key" :as="Link" :href="card.href" preserve-state preserve-scroll
                :aria-labelledby="`content-choice-${card.key}`"
                class="group flex min-w-0 flex-col rounded-xl border border-elevation-3 bg-elevation-1 text-left shadow-sm ring-0 transition-colors hover:border-brand-500 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand motion-reduce:transition-none dark:border-elevation-7 dark:bg-elevation-3 dark:shadow-none dark:hover:border-brand-400"
                :ui="{ body: 'flex flex-1 flex-col p-5 sm:p-6' }">
                <img :src="card.header" alt="" width="2560" height="1440" class="mb-5 h-auto w-full rounded-lg" />
                <h2 :id="`content-choice-${card.key}`" class="text-lg font-semibold text-highlighted">
                    {{ card.title }}
                </h2>
                <p class="mt-1 text-sm leading-relaxed text-muted">{{ card.description }}</p>
                <p class="mt-auto pt-5 text-xs text-muted">
                    {{ card.count }} · {{ t('groups.index.content.overview.active_count', { count: card.active }) }}
                </p>
                <span class="mt-4 flex items-center justify-between gap-3 text-sm font-semibold text-brand-700 dark:text-brand-300">
                    {{ card.action }}
                    <UIcon name="i-lucide-arrow-right" class="size-4 shrink-0" aria-hidden="true" />
                </span>
            </UCard>
        </div>
    </div>
</template>
