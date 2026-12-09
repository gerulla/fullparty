<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useDebounceFn, useMediaQuery, usePreferredReducedMotion, useResizeObserver } from '@vueuse/core'
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui'
import { useI18n } from 'vue-i18n'
import type { MemberNoteSeverity } from '@/Types/Groups'
import { memberNotePresentation } from '@/utils/memberNotePresentation'

const props = defineProps<{
    name: string
    avatarUrl?: string
    description?: string
    notesCount: number
    notesSeverity?: MemberNoteSeverity | null
    swipeTabs?: boolean
}>()
defineEmits<{ close: [] }>()
const section = defineModel<string>({ required: true })
const { t } = useI18n()
const sideRail = useMediaQuery('(min-width: 640px)')
const reducedMotion = usePreferredReducedMotion()
const notesColor = computed(() => memberNotePresentation(props.notesSeverity ?? 'info').color)
const items = computed(() => [
    { value: 'application', label: t(`groups.activities.management.queue.modal.inspector.${sideRail.value ? 'application' : 'details'}`), icon: 'i-lucide-sliders-horizontal' },
    { value: 'character', label: t('groups.activities.management.queue.modal.character'), icon: 'i-lucide-user-round' },
    { value: 'record', label: t('groups.activities.management.queue.modal.inspector.record'), icon: 'i-lucide-chart-no-axes-combined' },
    { value: 'notes', label: t('general.notes'), icon: 'i-lucide-sticky-note' },
])
const pages = ref<HTMLElement | null>(null)

function alignPage(animate: boolean) {
    const track = pages.value
    if (!props.swipeTabs || !track?.clientWidth) return
    const index = items.value.findIndex(item => item.value === section.value)
    const left = index * track.clientWidth
    if (index >= 0 && Math.abs(track.scrollLeft - left) > 1) {
        track.scrollTo({ left, behavior: animate && reducedMotion.value !== 'reduce' ? 'smooth' : 'instant' })
    }
}
watch(section, () => alignPage(true), { flush: 'post' })
useResizeObserver(pages, () => alignPage(false))

function selectSettledPage() {
    const track = pages.value
    if (!props.swipeTabs || !track?.clientWidth) return
    const index = Math.round(track.scrollLeft / track.clientWidth)
    if (Math.abs(track.scrollLeft - index * track.clientWidth) <= 1 && items.value[index]) {
        section.value = items.value[index].value
    }
}
// Older mobile browsers do not fire scrollend. Only commit once a page has snapped into place.
const afterScroll = useDebounceFn(selectSettledPage, 150)
</script>

<template>
    <div class="flex min-h-0 flex-col overflow-hidden">
        <TabsRoot v-model="section" :orientation="sideRail ? 'vertical' : 'horizontal'" :unmount-on-hide="false"
            class="grid min-h-0 flex-1 grid-rows-[auto_minmax(0,1fr)] overflow-hidden sm:grid-cols-[12rem_minmax(0,1fr)] sm:grid-rows-1">
            <div class="min-w-0 border-b border-default bg-elevated/40 p-3 sm:overflow-y-auto sm:border-e sm:border-b-0 sm:p-4">
                <div class="flex min-w-0 items-center gap-3 pb-3 sm:mb-3 sm:block sm:pb-0">
                    <UAvatar :src="avatarUrl" :alt="name" size="lg" class="shrink-0 sm:mb-3" />
                    <div class="min-w-0">
                        <p class="text-sm font-semibold wrap-anywhere text-highlighted">{{ name }}</p>
                        <p v-if="description" class="mt-1 text-xs wrap-anywhere text-muted">{{ description }}</p>
                        <slot name="identity" />
                    </div>
                    <UButton class="ms-auto shrink-0 sm:hidden" icon="i-lucide-x" color="neutral" variant="ghost"
                        :aria-label="t('general.close')" @click="$emit('close')" />
                </div>
                <TabsList :aria-label="t('groups.activities.management.queue.modal.inspector.application')"
                    class="grid grid-cols-4 gap-1 sm:flex sm:flex-col">
                    <TabsTrigger v-for="item in items" :key="item.value" :value="item.value"
                        class="flex min-h-10 min-w-0 cursor-pointer items-center justify-center gap-1 rounded-md px-1 py-2 text-xs leading-tight text-muted hover:text-default focus-visible:outline-2 focus-visible:outline-primary data-[state=active]:bg-default data-[state=active]:font-medium data-[state=active]:text-highlighted sm:justify-start sm:gap-2 sm:px-3 sm:text-sm"
                        :class="{ 'ring-1 ring-error ring-inset': item.value === 'notes' && notesCount > 0 && notesSeverity === 'critical' }">
                        <UIcon :name="item.icon" aria-hidden="true" class="hidden size-4 shrink-0 sm:block" />
                        {{ item.label }}
                        <UBadge v-if="item.value === 'notes' && notesCount" :label="String(notesCount)" size="xs" :color="notesColor" variant="soft" class="shrink-0 sm:ms-auto" />
                    </TabsTrigger>
                </TabsList>
                <div v-if="sideRail" class="pt-6 text-xs"><slot name="metadata" /></div>
            </div>

            <div ref="pages" class="min-h-0 min-w-0"
                :class="swipeTabs ? 'inspector-pages flex snap-x snap-mandatory overflow-x-auto overflow-y-hidden overscroll-x-contain' : 'overflow-hidden'"
                @scroll.passive="afterScroll()" @scrollend="selectSettledPage">
                <TabsContent v-for="item in items" :key="item.value" :value="item.value" :force-mount="swipeTabs"
                    :inert="swipeTabs && section !== item.value"
                    class="h-full min-w-0 overflow-y-auto overscroll-y-contain p-5 outline-none sm:p-6"
                    :class="{ 'w-full shrink-0 snap-start snap-always': swipeTabs }">
                    <header class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <h2 class="text-base font-medium text-highlighted">{{ item.value === 'application' ? t('groups.activities.management.queue.modal.inspector.application') : item.label }}</h2>
                        <div class="ms-auto flex items-center gap-2">
                            <slot name="actions" :section="item.value" />
                            <UButton class="hidden sm:inline-flex" icon="i-lucide-x" color="neutral" variant="ghost" :aria-label="t('general.close')" @click="$emit('close')" />
                        </div>
                    </header>
                    <div v-if="!sideRail && item.value === 'application'" class="mb-5 border-b border-default pb-5 text-xs">
                        <slot name="metadata" />
                    </div>
                    <slot :name="item.value" />
                </TabsContent>
            </div>
        </TabsRoot>
        <footer class="shrink-0 border-t border-default px-4 py-3 sm:px-5"
            :class="{ 'pb-[max(0.75rem,env(safe-area-inset-bottom))]': swipeTabs }"><slot name="footer" /></footer>
    </div>
</template>

<style scoped>
.inspector-pages { scrollbar-width: none; }
.inspector-pages::-webkit-scrollbar { display: none; }
</style>
