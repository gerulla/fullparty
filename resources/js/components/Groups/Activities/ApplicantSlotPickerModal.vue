<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { usePreferredReducedMotion } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import type { ApplicantSlotPickerRoster } from '@/Types/ActivityRoster'
import { useRosterParties } from '@/composables/useRosterParties'
import RosterSummarySeat from './RosterSummarySeat.vue'

const props = defineProps<{ roster: ApplicantSlotPickerRoster; name: string; avatar?: string; description?: string }>()
const emit = defineEmits<{ select: [slotId: number] }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()
const reducedMotion = usePreferredReducedMotion()
const parties = useRosterParties(() => props.roster.slots, () => props.roster.numbered)
const groups = computed(() => parties.value.map(party => ({
    ...party, filled: party.slots.filter(slot => slot.assigned_character_id != null).length,
})))
const partyKey = ref<string | null>(null)
const selected = computed(() => groups.value.find(party => party.key === partyKey.value))
const backButton = ref<HTMLButtonElement | null>(null)
let origin: HTMLButtonElement | null = null

watch(open, visible => {
    if (visible) {
        partyKey.value = null
        origin = null
    }
})

async function focusParty(key: string, event: MouseEvent) {
    origin = event.currentTarget as HTMLButtonElement
    partyKey.value = key
    await nextTick()
    backButton.value?.focus({ preventScroll: true })
}

async function showParties() {
    partyKey.value = null
    await nextTick()
    origin?.focus({ preventScroll: true })
}

function escapeParty(event: KeyboardEvent) {
    if (!selected.value) return
    event.preventDefault()
    void showParties()
}

function zoom(panel: Element, done: () => void, reverse = false) {
    if (reverse) {
        panel.setAttribute('inert', '')
        panel.setAttribute('aria-hidden', 'true')
    }
    if (!origin?.isConnected || reducedMotion.value === 'reduce') return done()
    const tile = origin.getBoundingClientRect()
    const full = panel.getBoundingClientRect()
    if (!full.width || !full.height) return done()
    const frames = [
        { transform: `translate(${tile.left - full.left}px, ${tile.top - full.top}px) scale(${tile.width / full.width}, ${tile.height / full.height})`, opacity: 0.35 },
        { transform: 'none', opacity: 1 },
    ]
    const animation = panel.animate(reverse ? frames.reverse() : frames, { duration: 200, easing: 'ease-out' })
    animation.finished.then(done, done)
}
</script>

<template>
    <UModal v-model:open="open" :title="t('groups.activities.management.manual_assignment.confirm')" :description="name"
        :content="{ onEscapeKeyDown: escapeParty }"
        :ui="{ content: 'w-[calc(100%-1.5rem)] max-w-lg overflow-hidden rounded-2xl bg-elevation-1 shadow-xl dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]',
            header: 'relative shrink-0 px-4 py-4 pe-14 sm:px-5 sm:pe-14', title: 'text-xl font-semibold tracking-tight text-highlighted',
            description: 'mt-3', close: 'end-3 top-3 rounded-lg', body: 'min-h-0 overflow-y-auto overscroll-contain p-4 sm:p-5' }">
        <template #description>
            <span class="flex items-center gap-2.5">
                <UAvatar :src="avatar" :alt="name" size="md" />
                <span class="min-w-0">
                    <span class="block text-base font-semibold wrap-anywhere text-highlighted">{{ name }}</span>
                    <span v-if="description" class="block text-sm wrap-anywhere text-muted">{{ description }}</span>
                </span>
            </span>
        </template>
        <template #body>
            <div v-if="groups.length" class="grid">
                <div class="col-start-1 row-start-1 space-y-3 transition-opacity motion-reduce:transition-none"
                    :class="{ 'pointer-events-none opacity-0': selected }" :inert="!!selected" :aria-hidden="selected ? true : undefined">
                    <h3 class="text-sm font-semibold text-highlighted">{{ t('groups.activities.management.slot_picker.choose_party') }}</h3>
                    <div class="grid grid-cols-2 gap-2 sm:gap-3">
                        <button v-for="party in groups" :key="party.key" type="button" class="min-w-0 cursor-pointer rounded-xl bg-elevation-2 p-2.5 text-start focus-visible:outline-2 focus-visible:outline-primary sm:p-3 dark:bg-elevation-3"
                            @click="focusParty(party.key, $event)">
                            <span class="mb-2 flex items-center gap-1">
                                <span class="flex-1 truncate text-sm font-semibold text-highlighted">{{ party.label }}</span>
                                <span class="text-xs tabular-nums text-muted">{{ party.filled }}/{{ party.slots.length }}</span>
                                <UIcon name="i-lucide-chevron-right" class="size-3.5 text-muted" />
                            </span>
                            <span class="grid grid-cols-4 gap-1">
                                <RosterSummarySeat v-for="slot in party.slots" :key="slot.id" :slot="slot" :party="party.label" icons="class" preview />
                            </span>
                        </button>
                    </div>
                </div>
                <Transition :css="false" @enter="(el, done) => zoom(el, done)" @leave="(el, done) => zoom(el, done, true)">
                    <section v-if="selected" :key="selected.key" class="col-start-1 row-start-1 origin-top-left self-center rounded-xl bg-elevation-2 p-4 sm:p-5 dark:bg-elevation-3">
                        <header class="mb-4 flex items-center gap-3">
                            <button ref="backButton" type="button" class="grid size-11 shrink-0 cursor-pointer place-items-center rounded-lg bg-elevation-1 text-toned focus-visible:outline-2 focus-visible:outline-primary dark:bg-elevation-4"
                                :aria-label="t('general.back')" @click="showParties"><UIcon name="i-lucide-arrow-left" class="size-5" /></button>
                            <div>
                                <h3 class="text-lg font-semibold text-highlighted">{{ selected.label }}</h3>
                                <p class="text-sm tabular-nums text-muted">{{ t('groups.activities.management.overview.assigned', { assigned: selected.filled, total: selected.slots.length }) }}</p>
                            </div>
                        </header>
                        <div class="grid grid-cols-4 gap-2">
                            <RosterSummarySeat v-for="slot in selected.slots" :key="slot.id" :slot="slot" :party="selected.label" expanded
                                :icons="roster.forkedTower ? 'both' : 'class'" :locked="roster.locked" @click="emit('select', slot.id)" />
                        </div>
                    </section>
                </Transition>
            </div>
            <p v-else class="text-sm text-muted">{{ t('groups.activities.management.roster.empty') }}</p>
        </template>
    </UModal>
</template>
