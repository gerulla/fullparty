<script setup lang="ts">
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
    kind: 'fill-ins' | 'bench' | 'missing'
    count: number
    total?: number
    legacy?: boolean
    legacyInitial?: boolean
}>()
const { t } = useI18n()
const headingId = useId()
const sections = {
    'fill-ins': { label: 'groups.activities.management.roster.fill_ins.title', icon: 'i-lucide-user-plus', accent: 'bg-info/10 text-info' },
    bench: { label: 'groups.activities.management.roster.bench', icon: 'i-lucide-armchair', accent: 'bg-primary/10 text-primary' },
    missing: { label: 'groups.activities.management.messages.absent_players', icon: 'i-lucide-user-round-x', accent: 'bg-error/10 text-error' },
}
const section = computed(() => sections[props.kind])
const occupancy = computed(() => props.total === undefined ? String(props.count) : `${props.count}/${props.total}`)
</script>

<template>
    <section :aria-labelledby="headingId" :class="legacy
        ? 'border border-default bg-muted shadow-sm transition-all duration-300 ease-in-out dark:bg-elevated/50'
        : 'min-w-0 rounded-2xl bg-elevation-1 shadow-sm ring-1 ring-inset ring-default/60 dark:bg-elevation-2'">
        <header v-if="legacy" class="flex items-center gap-3 border-b border-default px-5 py-4">
            <span class="grid size-9 place-items-center rounded-sm text-sm font-semibold text-inverted" :class="kind === 'fill-ins' ? 'bg-info' : 'bg-primary'">
                <span v-if="legacyInitial">{{ t(section.label).charAt(0) }}</span>
                <UIcon v-else :name="section.icon" class="size-4" />
            </span>
            <h3 :id="headingId" class="text-lg font-semibold text-toned">{{ t(section.label) }}</h3>
            <UBadge color="neutral" variant="outline" :label="occupancy" />
        </header>
        <header v-else class="flex items-center gap-2.5 px-4 pt-4 sm:px-5">
            <span class="grid size-8 shrink-0 place-items-center rounded-lg" :class="section.accent">
                <UIcon :name="section.icon" class="size-4.5" />
            </span>
            <h3 :id="headingId" class="min-w-0 flex-1 text-base leading-tight font-semibold tracking-tight text-highlighted sm:text-lg">{{ t(section.label) }}</h3>
            <UBadge v-if="total !== 0" variant="soft" color="neutral" class="shrink-0 rounded-full px-2.5 font-medium tabular-nums"
                :label="total === undefined ? occupancy : t('groups.activities.overview.board.filled_count', { count: occupancy })" />
        </header>
        <div :class="legacy ? 'p-5' : 'px-4 pt-3 pb-4 sm:px-5 sm:pt-4 sm:pb-5'">
            <slot />
        </div>
    </section>
</template>
