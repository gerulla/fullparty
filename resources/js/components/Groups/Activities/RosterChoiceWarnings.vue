<script setup lang="ts">
import { nextTick, onScopeDispose, shallowReactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivitySlot, RosterChoiceMismatch } from '@/Types/ActivityRoster'

const props = defineProps<{ board: HTMLElement | null; slots?: ActivitySlot[] }>()
const { t } = useI18n()
const notices = shallowReactive(new Map<number, { reference: HTMLElement; characterId: number; mismatch: RosterChoiceMismatch; timer: number }>())

function dismiss(slotId: number) {
    window.clearTimeout(notices.get(slotId)?.timer)
    notices.delete(slotId)
}

async function show(slotId: number, characterId: number, mismatch: RosterChoiceMismatch, seatGroup: Element | null) {
    await nextTick()
    const root = seatGroup?.isConnected ? seatGroup : props.board
    const reference = root?.querySelector<HTMLElement>(`[data-roster-cell="${slotId}"][data-roster-occupant="${characterId}"]`)
    if (!reference) return
    dismiss(slotId)
    notices.set(slotId, { reference, characterId, mismatch, timer: window.setTimeout(() => dismiss(slotId), 5000) })
}

watch(() => props.slots, slots => notices.forEach((notice, id) => {
    if (slots?.find(slot => slot.id === id)?.assigned_character_id !== notice.characterId) dismiss(id)
}))

function keepFocus(event: Event) { event.preventDefault() }
onScopeDispose(() => notices.forEach(notice => window.clearTimeout(notice.timer)))
defineExpose({ show })
</script>

<template>
    <UPopover v-for="[slotId, notice] in notices" :key="slotId" open :dismissible="false"
        :content="{ reference: notice.reference, side: 'bottom', align: 'start', sideOffset: 8, hideWhenDetached: true,
            onOpenAutoFocus: keepFocus, onCloseAutoFocus: keepFocus }"
        :ui="{ content: 'z-50 flex w-(--reka-popover-trigger-width) max-w-[calc(100vw-1rem)] items-start gap-2 rounded-lg bg-amber-100 p-3 shadow-lg ring-1 ring-amber-500/65 dark:bg-elevated dark:ring-warning/40' }">
        <template #content>
            <UIcon name="i-lucide-triangle-alert" class="mt-0.5 size-4 shrink-0 text-amber-800 dark:text-warning" />
            <p role="status" class="flex-1 text-sm leading-5 text-amber-950 dark:text-highlighted">{{ t('groups.activities.management.messages.choice_warning_' + notice.mismatch) }}</p>
            <UButton icon="i-lucide-x" size="xs" color="neutral" variant="ghost"
                class="not-dark:text-amber-800 not-dark:hover:bg-amber-200"
                :aria-label="t('groups.activities.management.management_warnings.dismiss')" @click="dismiss(slotId)" />
        </template>
    </UPopover>
</template>
