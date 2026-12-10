<script setup lang="ts">
import { onScopeDispose, shallowRef, watch } from 'vue'
import { useEventListener, useMediaQuery } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import type { ActivitySlot, RosterShortcutField } from '@/Types/ActivityRoster'
import { rosterDesktopMedia } from '@/composables/useRosterPointerGestures'
import { availablePartyKeys } from '@/utils/rosterApplicationChoices'
import { useRosterSquads } from '@/composables/useRosterSquads'

const props = defineProps<{
    board: HTMLElement | null
    slots?: ActivitySlot[]
    enabled: boolean
    previewParties: boolean
    previewSquad: boolean
    filterQueueToSquad?: (squadId: number) => boolean
}>()
const squads = useRosterSquads()
const previewSlotId = defineModel<number | null>('previewSlotId', { required: true })
const emit = defineEmits<{ open: [slot: ActivitySlot, field: RosterShortcutField, filtered: boolean, point: { x: number; y: number }] }>()
const desktop = useMediaQuery(rosterDesktopMedia)
const { t } = useI18n()
const hint = shallowRef<{ x: number; y: number; shift: boolean; key?: string } | null>(null)
let point: { x: number; y: number } | null = null
let pressed = false
let shiftHeld = false
let timer: ReturnType<typeof setTimeout> | undefined

function eligibleSlot(mode: 'edit' | 'party' | 'squad' = 'edit') {
    if (!point || pressed || (mode === 'edit' && !desktop.value) || (mode !== 'squad' && !props.enabled)) return
    const cell = document.elementFromPoint(point.x, point.y)?.closest<HTMLElement>('[data-roster-occupant]')
    if (!cell || !props.board?.contains(cell) || cell.closest('[inert],[aria-hidden="true"]')) return
    if (document.activeElement?.closest('input,textarea,select,[contenteditable="true"],[role="textbox"],[role="combobox"],[role="dialog"],[role="alertdialog"],[role="menu"]')) return
    return props.slots?.find(slot => slot.id === Number(cell.dataset.rosterCell ?? cell.dataset.summarySeat) && (mode === 'squad' || (mode === 'party' ? cell.draggable : !slot.is_bench))
        && slot.assigned_character_id === Number(cell.dataset.rosterOccupant))
}

function supports(slot: ActivitySlot, field: RosterShortcutField) {
    if (field === 'phantom') return slot.field_values.some(value => value.tentative_phantom_jobs?.length)
    return field === 'position' ? !!slot.shift_drop_positions : slot.field_values.some(value => value.source === 'character_classes')
}

function showHeldHint(shift = shiftHeld) {
    shiftHeld = shift
    if (timer) return
    const squadSlot = props.previewSquad ? eligibleSlot('squad') : undefined
    if (squadSlot && point && squads?.status(squadSlot.id)) {
        previewSlotId.value = squadSlot.id
        hint.value = { ...point, shift: false, key: 'S' }
        return
    }
    const partySlot = props.previewParties ? eligibleSlot('party') : undefined
    if (partySlot && point && availablePartyKeys(partySlot)) {
        previewSlotId.value = partySlot.id
        hint.value = { ...point, shift: false, key: 'P' }
        return
    }
    previewSlotId.value = null
    const slot = shift && eligibleSlot()
    hint.value = slot && point && (supports(slot, 'class') || supports(slot, 'position')) ? { ...point, shift: true } : null
}

function clear() {
    clearTimeout(timer)
    timer = undefined
    hint.value = null
    previewSlotId.value = null
}

useEventListener('pointermove', event => {
    point = event.pointerType === 'mouse' ? { x: event.clientX, y: event.clientY } : null
    pressed = !!event.buttons
    showHeldHint(event.shiftKey && !event.ctrlKey && !event.altKey && !event.metaKey)
}, { passive: true })
useEventListener('pointerdown', () => { pressed = true; clear() }, { capture: true })
useEventListener('pointerup', event => {
    point = event.pointerType === 'mouse' ? { x: event.clientX, y: event.clientY } : null
    pressed = false
    showHeldHint()
}, { capture: true })
useEventListener('pointerout', event => { if (!event.relatedTarget) { point = null; clear() } })
useEventListener('scroll', () => showHeldHint(), { capture: true, passive: true })
useEventListener('focusin', () => showHeldHint())
useEventListener('blur', () => { point = null; pressed = false; shiftHeld = false; clear() })
useEventListener('keyup', event => showHeldHint(event.shiftKey && !event.ctrlKey && !event.metaKey && !event.altKey))
useEventListener('keydown', event => {
    if (event.defaultPrevented || event.isComposing || event.repeat || event.ctrlKey || event.altKey || event.metaKey) return
    if (event.key === 'Shift') return showHeldHint(true)
    const key = event.key.toUpperCase()
    if (key === 'S' && event.shiftKey && point && props.filterQueueToSquad) {
        const slot = eligibleSlot('squad')
        const squadId = slot && squads?.index.value.bySlot.get(slot.id)
        if (squadId !== undefined && props.filterQueueToSquad(squadId)) {
            event.preventDefault()
            clear()
            hint.value = { ...point, shift: true, key }
            timer = setTimeout(clear, 700)
        }
        return
    }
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
watch(() => [props.previewParties, props.previewSquad, props.enabled, props.slots, squads?.index.value], () => showHeldHint())
onScopeDispose(clear)
</script>

<template>
    <Teleport to="body">
        <div v-if="hint" aria-hidden="true" class="pointer-events-none fixed z-[110] flex -translate-x-1/2 -translate-y-full items-center gap-1 rounded-md bg-black px-2 py-1 text-xs font-semibold text-white shadow-lg"
            :style="{ left: `clamp(var(--shortcut-margin), ${hint.x}px, calc(100vw - var(--shortcut-margin)))`, top: Math.max(28, hint.y - 12) + 'px', '--shortcut-margin': hint.key === 'P' || hint.key === 'S' ? '6rem' : '3rem' }">
            <img v-if="hint.shift" :src="'/keycaps/shift.svg'" alt="" class="size-5">
            <UIcon v-if="hint.shift && hint.key" name="i-lucide-plus" class="size-3" />
            <img v-if="hint.key" :src="'/keycaps/' + hint.key.toLowerCase() + '.svg'" alt="" class="size-5">
            <span v-if="hint.key === 'P'" class="whitespace-nowrap">{{ t('groups.activities.management.messages.valid_parties_only') }}</span>
            <span v-else-if="hint.key === 'S'" class="whitespace-nowrap">{{ t(hint.shift ? 'groups.activities.management.messages.filter_by_squad' : 'groups.activities.management.messages.squad_info') }}</span>
        </div>
    </Teleport>
</template>
