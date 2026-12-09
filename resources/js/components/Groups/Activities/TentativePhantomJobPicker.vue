<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivitySlotFieldSelection } from '@/Types/ActivityHolsters'
import type { AssignmentFieldOption } from './rosterAssignmentPicker'

const props = defineProps<{
    items: AssignmentFieldOption[]
    modelValue?: ActivitySlotFieldSelection
    disabled?: boolean
}>()
const emit = defineEmits<{ choose: [value: string | string[]] }>()
const { t } = useI18n()
const key = 'groups.activities.management.tentative_jobs.'
const shortlist = ref<string[] | null>(Array.isArray(props.modelValue) ? [...props.modelValue] : null)
const doubleTapMs = 360
let pendingTap: { job: string; timer: ReturnType<typeof setTimeout> } | null = null
let press: { id: number; x: number; y: number; second: boolean } | null = null
let ignoreClickUntil = 0

function clearTap() {
    if (pendingTap) clearTimeout(pendingTap.timer)
    pendingTap = null
}

function toggleJob(job: string) {
    clearTap()
    if (props.disabled) return
    const selected = shortlist.value ?? []
    if (selected.includes(job)) shortlist.value = selected.filter(id => id !== job)
    else if (selected.length < 3) shortlist.value = [...selected, job]
}

function startPress(job: string, event: PointerEvent) {
    if (event.button !== 0 || !event.isPrimary) return
    if (event.pointerType === 'mouse' && matchMedia('(min-width: 80rem) and (any-pointer: fine)').matches) {
        ignoreClickUntil = 0
        return
    }

    const second = pendingTap?.job === job
    clearTap()
    press = { id: event.pointerId, x: event.clientX, y: event.clientY, second }
}

function endPress(job: string, event: PointerEvent) {
    if (!press || event.pointerId !== press.id) return
    const { x, y, second } = press
    press = null
    // A browser may combine two taps into one click or synthesize another click after the second release.
    ignoreClickUntil = performance.now() + 700
    if (props.disabled || Math.hypot(event.clientX - x, event.clientY - y) > 10) return
    if (shortlist.value !== null) {
        toggleJob(job)
    } else if (second) {
        shortlist.value = [job]
    } else {
        pendingTap = { job, timer: setTimeout(() => {
            pendingTap = null
            emit('choose', job)
        }, doubleTapMs) }
    }
}

function clickJob(job: string) {
    if (props.disabled || performance.now() < ignoreClickUntil) return
    clearTap()
    if (shortlist.value !== null) toggleJob(job)
    else emit('choose', job)
}

function contextJob(job: string, event: MouseEvent) {
    const pointerType = 'pointerType' in event ? event.pointerType : null
    if (!press && event.button === 2 && pointerType !== 'touch' && pointerType !== 'pen') toggleJob(job)
}

function switchMode() {
    clearTap()
    shortlist.value = shortlist.value === null ? [] : null
}

onBeforeUnmount(clearTap)
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span v-if="shortlist" role="status" aria-live="polite"
                class="inline-flex items-center gap-1.5 rounded-full bg-primary/12 px-3 py-1 text-sm font-semibold text-primary">
                <UIcon name="i-lucide-list-checks" class="size-4" />
                {{ t(key + 'count', { count: shortlist.length }) }}
            </span>
            <UButton color="neutral" variant="ghost" size="sm" :disabled="disabled"
                :label="t(key + (shortlist ? 'final' : 'shortlist'))" @click="switchMode" />
        </div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <button v-for="item in items" :key="item.value" type="button"
                :aria-pressed="shortlist ? shortlist.includes(item.value) : modelValue === item.value"
                :disabled="disabled || (shortlist?.length === 3 && !shortlist.includes(item.value))"
                class="relative flex min-h-20 touch-manipulation select-none flex-col items-center justify-center gap-1.5 rounded-xl border border-default bg-elevated/50 px-2 py-3 text-center text-sm font-medium leading-tight text-highlighted transition-colors enabled:hover:bg-accented/60 focus-visible:outline-2 focus-visible:outline-primary disabled:opacity-45"
                :class="shortlist !== null
                    ? 'aria-pressed:border-orange-500 aria-pressed:bg-orange-500/15 aria-pressed:enabled:hover:bg-orange-500/20'
                    : 'aria-pressed:border-primary aria-pressed:bg-primary/10'"
                @pointerdown="startPress(item.value, $event)" @pointerup="endPress(item.value, $event)"
                @pointercancel="press = null" @contextmenu.prevent="contextJob(item.value, $event)"
                @keydown="ignoreClickUntil = 0" @click="clickJob(item.value)">
                <img v-if="item.meta?.transparent_icon_url || item.meta?.icon_url" :src="item.meta.transparent_icon_url || item.meta.icon_url || undefined"
                    alt="" draggable="false" class="size-8 object-contain" />
                <UIcon v-else name="i-lucide-venetian-mask" class="size-8 text-muted" />
                {{ item.label }}
                <UIcon v-if="item.isFavorite" name="mdi:heart" class="absolute start-2 top-2 size-3.5 text-red-500" />
                <UIcon v-if="shortlist?.includes(item.value)" name="i-lucide-circle-check" class="absolute end-2 top-2 size-4 text-orange-700 dark:text-orange-300" />
            </button>
        </div>
        <p v-if="!items.length" role="status" class="py-4 text-center text-sm text-muted">{{ t('general.no_results') }}</p>
        <div v-if="shortlist" class="sticky bottom-0 bg-default py-2">
            <UButton block size="lg" color="primary" icon="i-lucide-check" class="rounded-lg"
                :label="t(key + 'confirm')" :disabled="disabled || !shortlist.length" @click="emit('choose', [...shortlist])" />
        </div>
    </div>
</template>
