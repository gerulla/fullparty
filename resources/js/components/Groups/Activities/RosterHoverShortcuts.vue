<script setup lang="ts">
import { onScopeDispose, shallowRef, watch } from 'vue'
import { useEventListener, useMediaQuery } from '@vueuse/core'
import type { ActivitySlot, RosterShortcutField } from '@/Types/ActivityRoster'
import { rosterDesktopMedia } from '@/composables/useRosterPointerGestures'

const props = defineProps<{ board: HTMLElement | null; slots?: ActivitySlot[]; enabled: boolean }>()
const emit = defineEmits<{ open: [slot: ActivitySlot, field: RosterShortcutField, filtered: boolean, point: { x: number; y: number }] }>()
const desktop = useMediaQuery(rosterDesktopMedia)
const hint = shallowRef<{ x: number; y: number; shift: boolean; key?: string } | null>(null)
let point: { x: number; y: number } | null = null
let pressed = false
let timer: ReturnType<typeof setTimeout> | undefined

function eligibleSlot() {
    if (!point || pressed || !desktop.value || !props.enabled) return
    const cell = document.elementFromPoint(point.x, point.y)?.closest<HTMLElement>('[data-roster-cell][data-roster-occupant]')
    if (!cell || !props.board?.contains(cell) || cell.closest('[inert],[aria-hidden="true"]')) return
    if (document.activeElement?.closest('input,textarea,select,[contenteditable="true"],[role="textbox"],[role="combobox"],[role="dialog"],[role="alertdialog"],[role="menu"]')) return
    return props.slots?.find(slot => slot.id === Number(cell.dataset.rosterCell) && !slot.is_bench
        && slot.assigned_character_id === Number(cell.dataset.rosterOccupant))
}

function supports(slot: ActivitySlot, field: RosterShortcutField) {
    if (field === 'phantom') return slot.field_values.some(value => value.tentative_phantom_jobs?.length)
    return field === 'position' ? !!slot.shift_drop_positions : slot.field_values.some(value => value.source === 'character_classes')
}

function showShift(shift: boolean) {
    if (timer) return
    const slot = shift && eligibleSlot()
    hint.value = slot && point && (supports(slot, 'class') || supports(slot, 'position')) ? { ...point, shift: true } : null
}

function clear() {
    clearTimeout(timer)
    timer = undefined
    hint.value = null
}

useEventListener('pointermove', event => {
    point = event.pointerType === 'mouse' ? { x: event.clientX, y: event.clientY } : null
    pressed = !!event.buttons
    showShift(event.shiftKey && !event.ctrlKey && !event.altKey && !event.metaKey)
}, { passive: true })
useEventListener('pointerdown', () => { pressed = true; clear() }, { capture: true })
useEventListener('pointerup', () => { pressed = false }, { capture: true })
useEventListener('pointerout', event => { if (!event.relatedTarget) { point = null; clear() } })
useEventListener('scroll', () => showShift(!!hint.value?.shift), { capture: true, passive: true })
useEventListener('blur', () => { point = null; pressed = false; clear() })
useEventListener('keyup', event => showShift(event.shiftKey && !event.ctrlKey && !event.metaKey && !event.altKey))
useEventListener('keydown', event => {
    if (event.defaultPrevented || event.isComposing || event.repeat || event.ctrlKey || event.altKey || event.metaKey) return
    if (event.key === 'Shift') return showShift(true)
    const key = event.key.toUpperCase()
    if (!['C', 'R', 'T'].includes(key) || (key === 'T' && event.shiftKey)) return
    const field = key === 'T' ? 'phantom' : key === 'C' ? 'class' : 'position'
    const slot = eligibleSlot()
    if (!slot || !point || !supports(slot, field)) return
    event.preventDefault()
    clear()
    hint.value = { ...point, shift: event.shiftKey, key }
    timer = setTimeout(clear, 700)
    emit('open', slot, field, event.shiftKey, point)
})
watch(() => props.enabled, enabled => { if (!enabled && !timer) clear() })
onScopeDispose(clear)
</script>

<template>
    <Teleport to="body">
        <div v-if="hint" aria-hidden="true" class="pointer-events-none fixed z-[110] flex -translate-x-1/2 -translate-y-full items-center gap-1 rounded-md bg-black px-2 py-1 text-xs font-semibold text-white shadow-lg"
            :style="{ left: `clamp(3rem, ${hint.x}px, calc(100vw - 3rem))`, top: Math.max(28, hint.y - 12) + 'px' }">
            <img v-if="hint.shift" :src="'/keycaps/shift.svg'" alt="" class="size-5">
            <UIcon v-if="hint.shift && hint.key" name="i-lucide-plus" class="size-3" />
            <img v-if="hint.key" :src="'/keycaps/' + hint.key.toLowerCase() + '.svg'" alt="" class="size-5">
        </div>
    </Teleport>
</template>
