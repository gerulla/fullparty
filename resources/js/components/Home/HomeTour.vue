<script setup lang="ts">
import { computed, watch } from 'vue'
import { breakpointsTailwind, useBreakpoints } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import { homeTourSteps, type HomeTourStep } from '@/Types/V2Home'
import { useMedasTour } from '@/composables/useMedasTour'
import TourPopover from '@/components/Shared/TourPopover.vue'

const props = defineProps<{
    step: HomeTourStep
    hasHostedRuns: boolean
    empty: Partial<Record<HomeTourStep, boolean>>
}>()
const { t } = useI18n()
const { goTo, finish } = useMedasTour()
const breakpoints = useBreakpoints(breakpointsTailwind)
const desktop = breakpoints.greaterOrEqual('xl')
const mobile = breakpoints.smaller('md')
const pickers = ['activity', 'when', 'group']
const steps = computed(() => homeTourSteps.filter(key => {
    if (key === 'hosting') return props.hasHostedRuns
    if (key === 'groups') return desktop.value
    if (pickers.includes(key)) return !mobile.value
    return true
}))

// A resize or a resumed tour can remove the current target.
watch([steps, () => props.step], ([available, key]) => {
    if (!available.includes(key)) goTo(pickers.includes(key) ? 'search' : key === 'groups' ? 'runs' : 'groupRuns')
}, { immediate: true })

const index = computed(() => steps.value.indexOf(props.step))
const target = computed(() => {
    if (props.step === 'upcoming' || props.step === 'history') return 'applications'
    if (pickers.includes(props.step)) return 'picker'
    return props.step
})
const key = computed(() => 'medas_tour.steps.' + props.step)
const description = computed(() => {
    if (props.step === 'search' && mobile.value) return t(key.value + '.mobile')
    return t(key.value + (props.empty[props.step] ? '.empty' : '.body'))
})
function move(by: -1 | 1) {
    const next = steps.value[index.value + by]
    if (next) goTo(next)
    else if (by === 1) finish()
}
</script>

<template>
    <TourPopover :target="`[data-home-tour='${target}']`" :include="target === 'picker' ? '[data-home-tour=search] [role=search]' : undefined"
        :step="step" :index="index" :count="steps.length"
        :title="t(key + '.title')" :description="description"
        @skip="finish()" @back="move(-1)" @next="move(1)" />
</template>
