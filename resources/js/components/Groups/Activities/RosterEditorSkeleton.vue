<script setup lang="ts">
import { computed } from 'vue'
import { breakpointsTailwind, useBreakpoints } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { rosterEditorTabs, type RosterEditorPage, type RosterEditorTab } from '@/Types/ActivityManagement'
import RosterEditorBanner from './RosterEditorBanner.vue'

defineProps<{ group: RosterEditorPage['group']; section: RosterEditorTab }>()
const { t } = useI18n()
const breakpoints = useBreakpoints(breakpointsTailwind).current()
const visibleParties = computed(() => {
    if (breakpoints.value.includes('xl')) return 6
    if (breakpoints.value.includes('md')) return 3
    if (breakpoints.value.includes('sm')) return 2
    return 1
})
</script>

<template>
    <div>
        <span role="status" class="sr-only">{{ t('general.loading') }}</span>
        <RosterEditorBanner :group="group">
            <template #heading>
                <div aria-hidden="true" class="flex min-h-8 flex-wrap items-center gap-3 sm:min-h-9">
                    <USkeleton class="h-7 w-48 max-w-3/5 rounded-lg bg-white/25 sm:w-64" />
                    <USkeleton class="h-5 w-16 rounded-md bg-white/20" />
                </div>
            </template>
            <template #actions>
                <USkeleton aria-hidden="true" class="h-8 w-28 rounded-lg bg-white/25" />
                <USkeleton aria-hidden="true" class="h-8 w-24 rounded-lg bg-white/15" />
            </template>
            <template #facts>
                <div v-for="width in ['w-28', 'w-40', 'w-16', 'w-20', 'w-24']" :key="width" aria-hidden="true" class="min-w-0 space-y-2 py-0.5">
                    <USkeleton class="h-3 w-14 rounded bg-white/15" />
                    <USkeleton class="h-4 max-w-full rounded bg-white/25" :class="width" />
                </div>
            </template>
        </RosterEditorBanner>

        <div aria-hidden="true">
            <div class="mt-2 flex items-stretch border-b border-default">
                <div v-for="tab in rosterEditorTabs" :key="tab" class="flex min-h-11 flex-1 items-center justify-center gap-2 sm:flex-none sm:px-4"
                    :class="{ 'border-b-2 border-primary/40': tab === section }">
                    <USkeleton class="size-5 rounded sm:size-4" />
                    <USkeleton class="hidden h-3 w-16 rounded sm:block" />
                </div>
            </div>
            <div class="mt-3 flex min-h-9 items-center gap-2">
                <USkeleton class="h-8 w-28 rounded-md" />
                <USkeleton class="hidden h-8 w-36 rounded-md sm:block" />
                <USkeleton class="hidden h-8 w-24 rounded-md md:block" />
                <USkeleton v-for="i in 3" :key="i" class="hidden h-8 w-24 rounded-md xl:block" />
                <USkeleton class="ms-auto h-9 w-9 rounded-lg sm:w-28" />
            </div>
            <div class="mt-4 grid grid-cols-1 gap-2 p-0.5 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-6">
                <div v-for="party in visibleParties" :key="party">
                    <div class="flex min-h-11 items-center gap-2 border-t-2 border-default px-1">
                        <USkeleton class="h-3.5 w-14 rounded" />
                        <USkeleton class="h-3 w-6 rounded" />
                        <USkeleton class="ms-auto size-4 rounded" />
                    </div>
                    <div class="mt-1.5 grid gap-1.5">
                        <div v-for="seat in 8" :key="seat" class="min-w-0 space-y-2 rounded-lg bg-elevation-1 p-2.5 ring-1 ring-inset ring-default dark:bg-elevation-2">
                            <USkeleton class="h-2.5 w-12 rounded" />
                            <div class="flex items-center gap-2">
                                <USkeleton class="size-7 shrink-0 rounded-full" />
                                <USkeleton class="h-3 w-2/5 rounded" />
                            </div>
                            <USkeleton class="ms-auto h-2.5 w-1/3 rounded" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
