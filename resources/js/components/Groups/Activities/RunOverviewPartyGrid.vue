<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RunOverviewParty } from '@/Types/ActivityAttendee'
import { displayActivityPartyLabel } from '@/utils/activityPartyLabels'

const props = defineProps<{
    parties: RunOverviewParty[]
    focusedSlotId: number | null
    halfParty: boolean
    numberedParties: boolean
    spacious?: boolean
}>()
const { t } = useI18n()
const boardKey = 'groups.activities.overview.board'
const scroller = ref<HTMLElement | null>(null)
const maxSeats = computed(() => Math.max(...props.parties.map(party => party.slots.length)))
const focusedColumn = computed(() => props.parties.findIndex(party => party.slots.some(slot => slot.id === props.focusedSlotId)))
function partyLabel(party: RunOverviewParty) {
    return displayActivityPartyLabel(party.key, party.label, props.numberedParties, t(boardKey + '.party_label'))
}
const actingLabels = computed(() => {
    const labels = new Map<string, string>()
    if (!props.halfParty) return labels

    // Use party identity even if a template reorders A–F. Custom parties follow the board order.
    const byKey = new Map(props.parties.map(party => [party.key.toLowerCase(), party]))
    const standardKeys = ['party-a', 'party-b', 'party-c', 'party-d', 'party-e', 'party-f']
    const order = standardKeys.every(key => byKey.has(key)) ? standardKeys.map(key => byKey.get(key)!) : props.parties
    for (let index = 0; index < 3; index++) {
        labels.set(order[index].key, t(boardKey + '.acting_party', { party: partyLabel(order[index + 3]) }))
    }
    return labels
})

function scroll(direction: number) {
    const el = scroller.value
    if (el) el.scrollBy({ left: Math.round(el.clientWidth * 0.82) * direction, behavior: 'smooth' })
}

function focusAssignedParty() {
    const el = scroller.value
    const column = el?.children[focusedColumn.value]
    if (!el || !column || el.scrollWidth <= el.clientWidth) return
    const bounds = column.getBoundingClientRect()
    el.scrollTo({ left: el.scrollLeft + bounds.left - el.getBoundingClientRect().left - (el.clientWidth - bounds.width) / 2, behavior: 'auto' })
}
onMounted(focusAssignedParty)
watch(focusedColumn, focusAssignedParty, { flush: 'post' })
</script>

<template>
    <div class="relative">
        <UButton v-for="direction in [-1, 1]" :key="direction" color="neutral" variant="soft"
            class="absolute top-1/2 z-10 -translate-y-1/2 border border-white/10 bg-neutral-950/85 shadow-xl shadow-neutral-950/40 backdrop-blur-sm xl:hidden"
            :class="direction < 0 ? 'left-2' : 'right-2'" :icon="direction < 0 ? 'i-lucide-chevron-left' : 'i-lucide-chevron-right'"
            :aria-label="t(direction < 0 ? 'groups.activities.calendar.previous' : 'groups.activities.calendar.next')" @click="scroll(direction)" />

        <div ref="scroller" class="mx-3 grid auto-cols-[100%] grid-flow-col grid-rows-[auto_1fr] snap-x snap-mandatory gap-x-3 gap-y-2 overflow-x-auto scroll-smooth sm:auto-cols-[48%] lg:auto-cols-[31%] max-xl:[scrollbar-width:none] xl:grid-cols-[repeat(var(--party-count),minmax(13rem,24rem))] xl:snap-none xl:justify-evenly"
            :class="spacious ? 'xl:mx-4 xl:gap-4' : 'xl:mx-1 xl:gap-1'"
            :style="{ '--party-count': parties.length, '--seat-count': maxSeats }">
            <section v-for="party in parties" :key="party.key" class="row-span-2 grid min-w-0 snap-start grid-rows-subgrid">
                <header class="flex items-center justify-between gap-2 px-3 py-2.5">
                    <div class="min-w-0">
                        <p class="text-[10px] tracking-[0.22em] text-muted uppercase">{{ t(boardKey + '.party_label') }}</p>
                        <h3 class="text-sm font-semibold wrap-anywhere text-toned">{{ partyLabel(party) }}</h3>
                    </div>
                    <UBadge size="sm" color="neutral" variant="outline" :label="party.slots.filter(slot => slot.assigned_character_id !== null).length + '/' + party.slots.length" />
                </header>
                <div class="party-seats grid min-w-0 gap-y-[inherit]" :class="{ 'half-party': halfParty, 'has-acting-party': actingLabels.has(party.key) }">
                    <template v-for="(slot, index) in party.slots" :key="slot.id">
                        <header v-if="index === 4 && actingLabels.has(party.key)" class="flex min-w-0 flex-col justify-center border-t border-default px-3">
                            <p class="text-[10px] tracking-[0.22em] text-muted uppercase">{{ t(boardKey + '.party_label') }}</p>
                            <h4 class="line-clamp-2 text-sm font-semibold wrap-anywhere text-toned" :title="actingLabels.get(party.key)">{{ actingLabels.get(party.key) }}</h4>
                        </header>
                        <slot :slot="slot" />
                    </template>
                    <div v-for="n in maxSeats - party.slots.length" :key="'unused-' + n"
                        class="hidden items-center justify-center rounded-md border border-dashed border-default/70 bg-background/60 px-3 py-2 text-xs text-muted xl:flex">
                        {{ t(boardKey + '.no_slot') }}
                    </div>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.party-seats {
    grid-template-rows: repeat(var(--seat-count), 1fr);
}
/* Reserve the same height at the foot of D–F so all seats stay equally tall. */
.half-party {
    --acting-heading-height: 3.5rem;
    grid-template-rows: repeat(8, 1fr) var(--acting-heading-height);
}
.has-acting-party {
    grid-template-rows: repeat(4, 1fr) var(--acting-heading-height) repeat(4, 1fr);
}
</style>
