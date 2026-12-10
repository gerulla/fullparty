<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { breakpointsTailwind, createReusableTemplate, useBreakpoints } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import type { ActivitySlot, RosterMove } from '@/Types/ActivityRoster'
import type { QueueApplication } from '@/Types/ActivityQueue'
import { getQueueApplicationDragData, isQueueApplicationDrag, isRosterSlotDrag, setRosterSlotDragData } from './rosterDragData'
import { useRosterParties } from '@/composables/useRosterParties'
import { useRosterPartyDialog } from '@/composables/useRosterPartyDialog'
import RosterSummarySeat from './RosterSummarySeat.vue'

const props = defineProps<{
    slots: ActivitySlot[]
    numbered: boolean
    desktop: boolean
    forkedTower: boolean
    locked: boolean
    selectedParty: number | null
    previewPartyKeys?: string[]
}>()
const emit = defineEmits<{
    dragStart: [slotId: number]
    dragEnd: []
    edit: [slotId: number]
    assign: [payload: { slotId: number; application: QueueApplication }]
    swap: [move: RosterMove, event: DragEvent]
    jump: [firstSlotId: number]
}>()
const { t } = useI18n()
const small = useBreakpoints(breakpointsTailwind).smaller('md')
const { dialog, partyKey, hoveringParty, leaving, dwellMs, open, close, hoverParty, hoverDialog, clearDwell } = useRosterPartyDialog(small)
const iconChoices = ['class', 'phantom'] as const
const iconChoice = ref<typeof iconChoices[number]>('class')
const icons = computed(() => props.forkedTower ? (props.desktop ? 'both' : iconChoice.value) : 'class')
const parties = useRosterParties(() => props.slots, () => props.numbered)
const groups = computed(() => parties.value.map(party => ({
    ...party, firstId: party.slots[0].id, filled: party.slots.filter(slot => slot.assigned_character_id != null).length,
})))
const total = computed(() => groups.value.reduce((sum, group) => sum + group.slots.length, 0))
const filled = computed(() => groups.value.reduce((sum, group) => sum + group.filled, 0))
const dropTarget = ref<number | null>(null)
const draggedSeat = ref<ActivitySlot | null>(null)
const activeGroup = computed(() => groups.value.find(group => group.key === partyKey.value))
// Keep the original touch target mounted while its player travels between parties.
const dialogGroups = computed(() => groups.value.filter(group => group.key === partyKey.value || group.key === draggedSeat.value?.group_key))
const [DefineSeat, Seat] = createReusableTemplate<{ slot: ActivitySlot; party: string; expanded?: boolean }>()
watch(activeGroup, group => { if (!group && partyKey.value !== null) close() })
watch(() => props.locked, locked => { if (locked) clearDwell() })

function startDrag(event: DragEvent, slot: ActivitySlot) {
    if (props.desktop || props.locked || slot.assigned_character_id == null || !event.dataTransfer) {
        event.preventDefault()
        return
    }
    draggedSeat.value = slot
    emit('dragStart', slot.id)
    event.dataTransfer.effectAllowed = 'move'
    setRosterSlotDragData(event, slot)
}
function endDrag() {
    draggedSeat.value = null
    emit('dragEnd')
    dropTarget.value = null
    clearDwell()
}
function canMoveSeat(event: DragEvent) {
    return !props.desktop && draggedSeat.value !== null && isRosterSlotDrag(event)
}
function acceptsDrag(event: DragEvent) {
    return !props.locked && (isQueueApplicationDrag(event) || canMoveSeat(event))
}
function dragOver(event: DragEvent, slotId: number) {
    if (!acceptsDrag(event) || draggedSeat.value?.id === slotId) return
    event.preventDefault()
    if (event.dataTransfer) event.dataTransfer.dropEffect = isQueueApplicationDrag(event) ? 'copy' : 'move'
    dropTarget.value = slotId
}
function edit(id: number) {
    close()
    emit('edit', id)
}
function drop(event: DragEvent, slotId: number) {
    dropTarget.value = null
    if (!acceptsDrag(event)) return
    event.preventDefault()
    if (isQueueApplicationDrag(event)) {
        const application = getQueueApplicationDragData(event)
        if (application) {
            close()
            emit('assign', { slotId, application })
        }
    } else if (draggedSeat.value && draggedSeat.value.id !== slotId) {
        emit('swap', { sourceSlotId: draggedSeat.value.id, targetSlotId: slotId }, event)
    }
}
</script>

<template>
    <section class="@container min-w-0 rounded-2xl bg-elevation-1 p-3 shadow-sm ring-1 ring-default sm:p-5 dark:bg-elevation-2" aria-labelledby="job-summary-heading"
        :style="{ '--roster-hold-duration': dwellMs + 'ms' }">
        <header class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 id="job-summary-heading" class="text-lg leading-tight font-semibold tracking-tight text-highlighted">{{ t('groups.activities.management.roster.alliance_roster') }}</h2>
                <p class="mt-1 text-sm tabular-nums text-muted">{{ t('groups.activities.management.overview.assigned', { assigned: filled, total }) }}</p>
            </div>
            <div v-if="forkedTower && !desktop" role="group" :aria-label="t('groups.activities.management.roster.job_icons')"
                class="inline-flex gap-0.5 rounded-lg bg-elevation-2 p-1 dark:bg-elevation-3">
                <UButton v-for="choice in iconChoices" :key="choice" size="sm" color="neutral" :variant="iconChoice === choice ? 'soft' : 'ghost'"
                    :aria-pressed="iconChoice === choice" class="rounded-md" :class="{ 'bg-elevation-1 text-highlighted shadow-sm dark:bg-elevation-4': iconChoice === choice }"
                    :label="t('groups.activities.management.roster.icons_' + choice)" @click="iconChoice = choice" />
            </div>
        </header>

        <DefineSeat v-slot="{ slot, party, expanded }">
            <slot v-if="desktop" name="desktop-seat" :slot="slot" :party="party" />
            <RosterSummarySeat v-else :slot="slot" :party="party" :icons="expanded && forkedTower ? 'both' : icons" :locked="locked" draggable
                :expanded="expanded" :targeted="dropTarget === slot.id" @click="edit(slot.id)"
                @dragstart="startDrag($event, slot)" @dragend="endDrag" @dragover="dragOver($event, slot.id)"
                @dragleave="dropTarget = null" @drop="drop($event, slot.id)" />
        </DefineSeat>
        <div v-if="groups.length" class="grid grid-cols-2 gap-2 lg:grid-cols-3 @sm:gap-3">
            <section v-for="group in groups" :key="group.key" class="relative min-w-0 rounded-xl bg-elevation-2 p-2.5 @sm:p-3 dark:bg-elevation-3"
                :data-party-preview="previewPartyKeys ? (previewPartyKeys.includes(group.key) ? 'available' : 'dimmed') : undefined"
                :data-summary-party="small ? group.key : undefined"
                :data-roster-holding="hoveringParty === group.key ? '' : undefined"
                :class="{ 'ring-1 ring-primary': group.firstId === selectedParty }"
                @dragover="small && acceptsDrag($event) && hoverParty(group.key)"
                @dragleave="small && !$event.currentTarget.contains($event.relatedTarget) && clearDwell()">
                <h3>
                    <component :is="small || desktop ? 'button' : 'span'" :type="small || desktop ? 'button' : undefined"
                        :aria-haspopup="small ? 'dialog' : undefined"
                        :class="{ 'after:absolute after:inset-0 after:rounded-xl': small, 'hover:text-primary focus-visible:outline-primary': desktop || small }"
                        class="mb-2 flex w-full items-center gap-1 rounded text-start text-sm font-semibold text-highlighted"
                        @click="small ? open(group.key) : desktop && emit('jump', group.firstId)">
                        <span class="min-w-0 flex-1 truncate">{{ group.label }}</span>
                        <span class="text-xs font-medium tabular-nums text-muted">{{ group.filled }}/{{ group.slots.length }}</span>
                        <UIcon v-if="desktop || small" name="i-lucide-chevron-right" class="size-3.5 text-muted" />
                    </component>
                </h3>
                <div class="party-slots grid grid-cols-4 gap-1">
                    <template v-for="slot in group.slots" :key="slot.id">
                        <RosterSummarySeat v-if="small" :slot="slot" :party="group.label" :icons="icons" preview />
                        <Seat v-else :slot="slot" :party="group.label" />
                    </template>
                </div>
            </section>
        </div>
        <p v-else class="text-sm text-muted">{{ t('groups.activities.management.roster.empty') }}</p>

        <dialog v-if="small" ref="dialog" data-roster-party-dialog aria-labelledby="roster-party-title"
            :data-leaving="leaving ? '' : undefined"
            class="fixed inset-0 m-0 h-dvh max-h-none w-full max-w-none place-items-center overflow-hidden bg-transparent p-5 text-default open:grid backdrop:bg-black/60"
            @cancel.prevent="close()" @click.self="close()" @dragover="acceptsDrag($event) && hoverDialog($event.target === $event.currentTarget)">
            <section data-party-surface class="max-h-[85dvh] w-full max-w-lg overflow-y-auto rounded-2xl bg-elevation-1 p-4 shadow-xl ring-1 ring-default sm:p-5 dark:bg-elevation-2">
                <header class="mb-4 flex items-center justify-between gap-3">
                    <div>
                        <h2 id="roster-party-title" class="text-xl font-semibold tracking-tight text-highlighted">{{ activeGroup?.label }}</h2>
                        <p v-if="activeGroup" class="mt-1 text-sm tabular-nums text-muted">{{ t('groups.activities.management.overview.assigned', { assigned: activeGroup.filled, total: activeGroup.slots.length }) }}</p>
                    </div>
                    <UButton icon="i-lucide-x" color="neutral" variant="ghost" class="rounded-full" :aria-label="t('general.close')" @click="close()" />
                </header>
                <div v-for="group in dialogGroups" v-show="group.key === partyKey" :key="group.key" class="grid grid-cols-4 gap-2">
                    <Seat v-for="slot in group.slots" :key="slot.id" :slot="slot" :party="group.label" :expanded="true" />
                </div>
            </section>
        </dialog>
    </section>
</template>

<style scoped>
dialog[data-leaving] {
    background-color: color-mix(in srgb, var(--ui-primary) 50%, transparent);
    transition: background-color var(--roster-hold-duration) linear;
}
</style>
