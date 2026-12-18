<script setup lang="ts">
import { breakpointsTailwind, createReusableTemplate, useBreakpoints } from '@vueuse/core'
import { Link } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import type { RosterEditorPage } from '@/Types/ActivityManagement'

defineProps<{ group: RosterEditorPage['group']; activityType?: string; image?: string | null }>()
const compact = useBreakpoints(breakpointsTailwind).smaller('xl')
const [DefineBreadcrumb, Breadcrumb] = createReusableTemplate()
</script>

<template>
    <DefineBreadcrumb>
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-medium">
            <Link :href="route('groups.dashboard.activities.index', group.slug)"
                class="inline-flex items-center gap-1 rounded hover:underline focus-visible:outline-2">
                <UIcon name="i-lucide-arrow-left" class="size-3.5 shrink-0" />{{ group.name }}
            </Link>
            <span aria-hidden="true" class="opacity-60">/</span>
            <span v-if="activityType" aria-current="page">{{ activityType }}</span>
            <USkeleton v-else aria-hidden="true" class="h-3 w-28 max-w-full rounded xl:bg-white/20" />
        </div>
    </DefineBreadcrumb>

    <div v-if="compact" class="mb-2 flex min-h-7 items-center text-toned"><Breadcrumb /></div>
    <div class="relative isolate overflow-hidden rounded-2xl bg-zinc-900 text-white">
        <img v-if="image" alt="" :src="image" class="absolute inset-0 -z-20 size-full object-cover object-center" />
        <div class="absolute inset-0 -z-10 bg-linear-to-r from-black/85 via-black/60 to-black/30" />
        <div class="absolute inset-0 -z-10 bg-linear-to-t from-black/90 via-black/30 to-transparent" />
        <div class="grid min-h-44 content-end gap-y-4 p-4 sm:p-5 lg:grid-cols-[minmax(0,1fr)_auto] lg:gap-x-5 lg:px-7 lg:py-6">
            <div class="min-w-0 space-y-2.5">
                <div v-if="!compact" class="text-white/85"><Breadcrumb /></div>
                <slot name="heading" />
            </div>
            <div class="order-last flex flex-wrap items-end gap-2 lg:order-none"><slot name="actions" /></div>
            <dl class="grid grid-cols-2 gap-x-5 gap-y-3 border-t border-white/20 pt-3 sm:flex sm:flex-wrap sm:gap-x-8 lg:col-span-2">
                <slot name="facts" />
            </dl>
            <slot name="notes" />
        </div>
    </div>
</template>
