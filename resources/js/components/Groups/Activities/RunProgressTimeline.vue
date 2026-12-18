<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, useTemplateRef, watch } from 'vue'
import { usePreferredReducedMotion } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import type { CompletionMilestoneInput, CompletionProgressRow } from '@/Types/ActivityManagement'

const props = defineProps<{
    rows: CompletionProgressRow[]
    point: string
    manual: boolean
    values: Record<string, CompletionMilestoneInput>
    errors: Record<string, string>
}>()
const emit = defineEmits<{
    select: [key: string]
    update: [key: string, field: keyof CompletionMilestoneInput, value: string]
}>()
const { t } = useI18n()
const copy = 'groups.activities.management.complete_activity_modal.'
const timeline = copy + 'timeline.'
const id = useId()
const timelineElement = useTemplateRef<HTMLElement>('timelineElement')
const expanded = ref(props.point)
const motion = usePreferredReducedMotion()
const cursor = ref<number | null>(null)
const segmentStart = ref(-1)
const revealDuration = 1000
const panelStart = 400
const panelDuration = 240
const arrivalDuration = panelStart + panelDuration
const phasesPerRow = 3
let frame = 0
let deadlineTimer = 0
let phasePosition = 0
const rewinding = ref(false)
const revealing = computed(() => cursor.value !== null)
const picking = computed(() => props.manual && !props.point)
const visibleRows = computed(() => picking.value ? props.rows.filter(r => r.isPoint) : props.rows)
const pointIndex = computed(() => props.rows.findIndex(row => row.key === props.point))
const kills = (key: string) => Math.max(0, Math.trunc(Number(props.values[key]?.kills) || 0))
const percent = (key: string) => props.values[key]?.best_progress_percent?.trim() ?? ''

function isChoice(row: CompletionProgressRow, index: number) {
    return props.manual && row.isPoint && (!props.point || index > pointIndex.value)
}

function isChecked(row: CompletionProgressRow, index: number) {
    return !picking.value && !isChoice(row, index) && row.key !== props.point
        && (cursor.value === null || index <= cursor.value)
        && kills(row.key) > 0
}

function description(row: CompletionProgressRow) {
    if (picking.value) return ''
    const result = props.values[row.key]
    if (!result?.kills && !percent(row.key)) return t(timeline + 'unrecorded')
    return [result?.kills ? t(timeline + (row.isCheckpoint ? 'pass_count' : 'kill_count'), kills(row.key)) : '', percent(row.key) ? percent(row.key) + '%' : ''].filter(Boolean).join(' · ')
}

function select(row: CompletionProgressRow) {
    const began = performance.now()
    const index = props.rows.findIndex(r => r.key === row.key)
    rewinding.value = props.manual && index < pointIndex.value
    const previous = pointIndex.value
    emit('select', row.key)
    stopClock()
    if (props.manual && motion.value !== 'reduce' && index !== previous) {
        // Continue a partially drawn check or connector when the target moves forward.
        // A former target starts its green check sequence when it becomes a passed row.
        const start = rewinding.value ? index * phasesPerRow
            : cursor.value !== null && cursor.value < previous ? phasePosition
            : Math.max(0, previous) * phasesPerRow
        segmentStart.value = Math.floor(start / phasesPerRow)
        expanded.value = ''
        animateSelection(row.key, index, start, began)
    } else {
        cursor.value = null
        expanded.value = row.key
    }
    nextTick(() => document.getElementById(id + '-row-' + row.key)?.focus({ preventScroll: true }))
}

function stopClock() {
    cancelAnimationFrame(frame)
    window.clearTimeout(deadlineTimer)
}

function animateSelection(key: string, target: number, start: number, began: number) {
    const arrival = target * phasesPerRow
    const checkDuration = start < arrival ? revealDuration - arrivalDuration : 0
    const duration = checkDuration + arrivalDuration

    // Checks, connectors and the final accordion share one clock. A slow frame
    // catches up to the click's deadline instead of delaying each following row.
    function draw() {
        const elapsed = performance.now() - began
        if (elapsed >= duration) {
            finishReveal()
            return
        }
        if (elapsed < checkDuration) {
            phasePosition = start + (arrival - start) * elapsed / checkDuration
            cursor.value = Math.floor(phasePosition / phasesPerRow)
            timelineElement.value?.style.setProperty('--row-phase', String(phasePosition % phasesPerRow))
        } else {
            const arrivalElapsed = elapsed - checkDuration
            cursor.value = target
            timelineElement.value?.style.setProperty('--arrival-offset', -arrivalElapsed + 'ms')
            if (arrivalElapsed >= panelStart) expanded.value = key
        }
        frame = requestAnimationFrame(draw)
    }
    deadlineTimer = window.setTimeout(finishReveal, Math.max(0, began + duration - performance.now()))
    draw()
}

function finishReveal() {
    if (!revealing.value) return
    stopClock()
    expanded.value = props.point
    cursor.value = null
}

function toggleRow(row: CompletionProgressRow, index: number) {
    if (isChoice(row, index)) return select(row)
    rewinding.value = false
    if (revealing.value) {
        finishReveal()
        expanded.value = row.key
    } else {
        expanded.value = expanded.value === row.key ? '' : row.key
    }
}

watch(motion, preference => { if (preference === 'reduce') finishReveal() })
onBeforeUnmount(stopClock)

function changeKills(key: string, delta: number) {
    emit('update', key, 'kills', String(Math.max(0, kills(key) + delta)))
}

watch(() => props.errors, errors => {
    const first = props.rows.find(row => errors[row.key + '.kills'] || errors[row.key + '.best_progress_percent'])
    if (first) {
        finishReveal()
        expanded.value = first.key
    }
}, { immediate: true })
</script>

<template>
    <section ref="timelineElement" class="space-y-4" :class="{ 'timeline-revealing': revealing, 'timeline-rollback': rewinding }" :aria-label="t(copy + 'milestones')">
        <Transition name="timeline-fold">
            <div v-if="picking" class="grid">
                <div class="min-h-0 overflow-hidden space-y-1">
                    <h3 class="text-lg font-semibold tracking-tight text-highlighted">{{ t(timeline + 'choose') }}</h3>
                    <p class="text-sm leading-relaxed text-muted">{{ t(timeline + 'choose_help') }}</p>
                </div>
            </div>
        </Transition>
        <ol class="space-y-2" :style="{ '--panel-start': panelStart + 'ms', '--panel-duration': panelDuration + 'ms' }">
            <li v-for="(row, index) in visibleRows" :key="row.key" class="relative ps-7 sm:ps-9"
                :class="{ moving: cursor === index && index < pointIndex, arriving: cursor === index && row.key === point }">
                <span v-if="index < visibleRows.length - 1" aria-hidden="true"
                    class="absolute start-[9px] top-7 -bottom-9 w-0.5 bg-accented sm:start-[11px]">
                    <span v-if="!picking && index < pointIndex && (cursor === null || index <= cursor)"
                        class="route-line absolute inset-0 origin-top bg-success" />
                </span>
                <span aria-hidden="true" class="absolute start-0 top-[17px] grid size-5 place-items-center rounded-full bg-elevation-1 ring-2 ring-inset ring-accented dark:bg-elevation-2 sm:size-6">
                    <template v-if="row.key === point && (cursor === null || cursor === index)">
                        <span class="flag-ring absolute inset-0 rounded-full border-2 border-primary" />
                        <UIcon name="i-lucide-flag" class="flag-icon relative size-3 text-primary" />
                    </template>
                    <template v-else-if="isChecked(row, index)">
                        <span class="check-face absolute inset-0 rounded-full bg-success" />
                        <UIcon name="i-lucide-check" class="check-icon relative size-3.5 text-inverted" />
                    </template>
                </span>
                <button v-if="manual && row.isPoint && index < pointIndex && isChecked(row, index)"
                    type="button" class="absolute -start-1 top-[13px] size-7 rounded-full hover:ring-2 hover:ring-success/60 focus-visible:outline-2 focus-visible:outline-success sm:size-8"
                    :aria-label="t(timeline + 'rewind_to', { name: row.label })"
                    :title="t(timeline + 'rewind_to', { name: row.label })" @click="select(row)" />
                <div class="relative overflow-hidden rounded-xl border"
                    :class="!revealing && row.key === point ? 'border-primary bg-primary/5' : 'border-default bg-elevation-1 dark:bg-elevation-3'">
                    <span v-if="cursor === index && row.key === point" aria-hidden="true"
                        class="target-outline pointer-events-none absolute inset-0 z-10 rounded-[inherit] ring-1 ring-inset ring-primary" />
                    <div class="flex items-center gap-1 pe-1.5 sm:pe-2">
                        <button :id="id + '-row-' + row.key" type="button"
                            class="min-h-14 min-w-0 flex-1 rounded-lg px-3 py-2.5 text-start outline-offset-[-3px] hover:bg-accented/40 focus-visible:outline-2 focus-visible:outline-primary sm:px-4"
                            :aria-expanded="isChoice(row, index) ? undefined : expanded === row.key"
                            :aria-controls="expanded === row.key ? id + '-panel-' + row.key : undefined"
                            @click="toggleRow(row, index)">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="break-words font-semibold leading-snug text-highlighted">{{ row.label }}</span>
                                <span v-if="row.key === point && (cursor === null || cursor === index)" class="row-description rounded-md bg-primary/15 px-1.5 py-0.5 text-xs font-medium text-primary">{{ t(timeline + 'furthest') }}</span>
                            </span>
                            <Transition name="undo-fade">
                                <span v-if="!isChoice(row, index) && (rewinding || cursor === null || index <= cursor)"
                                    class="row-description mt-0.5 block text-xs text-muted">{{ description(row) }}</span>
                            </Transition>
                        </button>
                        <Transition name="undo-fade">
                            <div v-if="!isChoice(row, index) && (rewinding || !revealing || index < segmentStart || expanded === point)"
                                class="row-tools flex items-center gap-1" :class="{ 'reveal-tools': revealing && !rewinding && index >= segmentStart }">
                                <div class="flex shrink-0 rounded-lg bg-muted">
                                    <UButton v-for="delta in [-1, 1]" :key="delta" type="button" color="neutral" variant="ghost"
                                        class="size-8 justify-center rounded-lg sm:size-9"
                                        :icon="delta < 0 ? 'i-lucide-minus' : 'i-lucide-plus'"
                                        :aria-label="t(timeline + (delta < 0 ? 'subtract' : 'add') + (row.isCheckpoint ? '_pass' : ''), { name: row.label })"
                                        :disabled="delta < 0 && kills(row.key) === 0" @click="changeKills(row.key, delta)" />
                                </div>
                                <UButton type="button" color="neutral" variant="ghost" class="size-8 shrink-0 justify-center rounded-lg"
                                    :icon="expanded === row.key ? 'i-lucide-chevron-up' : 'i-lucide-chevron-down'"
                                    :aria-label="row.label" :aria-expanded="expanded === row.key"
                                    @click="toggleRow(row, index)" />
                            </div>
                        </Transition>
                    </div>
                    <Transition name="encounter-expand" :css="!(revealing && row.key === point)">
                        <div v-if="!isChoice(row, index) && expanded === row.key" :id="id + '-panel-' + row.key" class="encounter-panel grid">
                            <div class="min-h-0 overflow-hidden">
                                <div class="panel-contents space-y-3 px-3 pb-3 sm:px-4 sm:pb-4">
                                    <div class="flex flex-wrap items-start gap-3 border-t border-default pt-3">
                                        <img v-if="row.bannerUrl" :src="row.bannerUrl" alt=""
                                            class="h-20 w-full rounded-lg object-cover sm:h-24 sm:w-24" />
                                        <div class="min-w-0 flex-1 basis-36 space-y-3">
                                            <div class="grid grid-cols-2 gap-2">
                                                <UFormField v-for="field in (['kills', 'best_progress_percent'] as const)" :key="field"
                                                    :label="t(field === 'kills' && row.isCheckpoint ? timeline + 'passes' : copy + field)" :error="errors[row.key + '.' + field]">
                                                    <UInput :model-value="values[row.key]?.[field] ?? '0'" :inputmode="field === 'kills' ? 'numeric' : 'decimal'"
                                                        type="text" class="w-full" :ui="{ base: 'rounded-lg' }"
                                                        @blur="!values[row.key]?.[field]?.trim() && emit('update', row.key, field, '0')"
                                                        @update:model-value="emit('update', row.key, field, String($event))" />
                                                </UFormField>
                                            </div>
                                            <UProgress v-if="percent(row.key) && Number.isFinite(Number(percent(row.key)))"
                                                :model-value="Math.min(100, Math.max(0, Number(percent(row.key))))"
                                                :max="100" size="xs" :aria-label="t(copy + 'best_progress_percent')" />
                                        </div>
                                    </div>
                                    <UButton v-if="row.isPoint && row.key !== point" type="button" color="neutral" variant="ghost"
                                        icon="i-lucide-flag" class="rounded-lg" :label="t(timeline + 'set_point')" @click="select(row)" />
                                </div>
                            </div>
                        </div>
                    </Transition>
                </div>
            </li>
        </ol>
        <Transition name="timeline-fold">
            <div v-if="!picking" class="grid"><div class="min-h-0 overflow-hidden px-0.5 pb-0.5"><slot /></div></div>
        </Transition>
    </section>
</template>

<style scoped>
@property --encounter-sweep {
    syntax: '<angle>';
    inherits: false;
    initial-value: 0deg;
}

.row-description { transition: opacity 160ms ease-out; }
.timeline-rollback .undo-fade-leave-active { pointer-events: none; animation: none; transition: opacity 140ms ease-out; }
.timeline-rollback .undo-fade-leave-to { opacity: 0; }

.timeline-revealing {
    /* Sample each keyframe from the same clock, including when a click changes the target. */
    --first: calc(-1s * clamp(0, var(--row-phase), 1));
    --second: calc(-1s * clamp(0, var(--row-phase) - 1, 1));
    --third: calc(-1s * clamp(0, var(--row-phase) - 2, 1));
}
.moving .check-face {
    mask-image: conic-gradient(#000 0deg var(--encounter-sweep), transparent var(--encounter-sweep) 360deg);
    animation: clock-fill 1s ease-in-out var(--first) both paused;
}
.moving .check-icon {
    animation: mark-in 1s ease-out var(--second) both paused;
}
.moving .row-description {
    animation: detail-in 1s ease-out var(--second) both paused;
}
.moving .route-line {
    animation: line-down 1s linear var(--third) both paused;
}
.arriving .flag-ring { animation: detail-in 110ms ease-out var(--arrival-offset) both paused; }
.arriving .flag-icon { animation: mark-in 160ms ease-out calc(var(--arrival-offset) + 60ms) both paused; }
.arriving .row-description { animation: detail-in 150ms ease-out calc(var(--arrival-offset) + 100ms) both paused; }
.arriving .target-outline { animation: outline-across 220ms ease-in-out calc(var(--arrival-offset) + var(--panel-start) - 220ms) both paused; }
.arriving .encounter-panel { animation: panel-open var(--panel-duration) cubic-bezier(.2,.7,.25,1) calc(var(--arrival-offset) + var(--panel-start)) both paused; }
.arriving .panel-contents, .reveal-tools { animation: detail-in 160ms ease-out calc(var(--arrival-offset) + var(--panel-start) + 60ms) both paused; }

.encounter-expand-enter-active { transition: grid-template-rows 240ms cubic-bezier(.2,.7,.25,1); }
.encounter-expand-enter-from { grid-template-rows: 0fr; }
.encounter-expand-enter-to { grid-template-rows: 1fr; }
.encounter-expand-enter-active .panel-contents { transition: opacity 160ms ease-out 60ms; }
.encounter-expand-enter-from .panel-contents { opacity: 0; }
.timeline-rollback .encounter-expand-leave-active { pointer-events: none; transition: grid-template-rows 180ms ease-out, opacity 140ms ease-out; }
.timeline-rollback .encounter-expand-leave-from { grid-template-rows: 1fr; }
.timeline-rollback .encounter-expand-leave-to { grid-template-rows: 0fr; opacity: 0; }
.timeline-fold-enter-active, .timeline-fold-leave-active { transition: grid-template-rows 240ms ease, opacity 160ms ease; }
.timeline-fold-enter-from, .timeline-fold-leave-to { grid-template-rows: 0fr; opacity: 0; }
.timeline-fold-enter-to, .timeline-fold-leave-from { grid-template-rows: 1fr; }

@keyframes clock-fill { to { --encounter-sweep: 360deg; } }
@keyframes mark-in {
    from { opacity: 0; transform: scale(.35); }
    70% { opacity: 1; transform: scale(1.13); }
    to { opacity: 1; transform: scale(1); }
}
@keyframes line-down { from { transform: scaleY(0); } to { transform: scaleY(1); } }
@keyframes detail-in { from { opacity: 0; } to { opacity: 1; } }
@keyframes panel-open { from { grid-template-rows: 0fr; } to { grid-template-rows: 1fr; } }
@keyframes outline-across { from { clip-path: inset(0 100% 0 0); } to { clip-path: inset(0); } }

@media (prefers-reduced-motion: reduce) {
    .row-description, .timeline-rollback .undo-fade-leave-active, .timeline-fold-enter-active, .timeline-fold-leave-active,
    .encounter-expand-enter-active, .encounter-expand-enter-active .panel-contents, .timeline-rollback .encounter-expand-leave-active {
        transition: none;
    }
}
</style>
