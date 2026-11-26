<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { SelectedHolsterLoadout } from '@/Types/ActivityHolsters'
import { holsterPairKey } from '@/utils/holsterPlanner'
import HolsterPairPanel from './HolsterPairPanel.vue'

defineProps<{ anySelected: boolean; selections: SelectedHolsterLoadout[] }>()
const { t } = useI18n()
</script>

<template>
    <div v-if="anySelected" class="flex items-start gap-3 rounded-lg border border-primary bg-primary/5 p-3">
        <UIcon name="i-lucide-infinity" class="mt-0.5 size-5 shrink-0 text-primary" />
        <div class="min-w-0 flex-1">
            <p class="text-sm font-medium">{{ t('holsters.any') }}</p>
            <p class="text-xs text-muted">{{ t('holsters.any_description') }}</p>
        </div>
        <slot name="remove-any" />
    </div>
    <ul v-else-if="selections.length" class="grid grid-cols-1 gap-3">
        <li v-for="selection in selections" :key="holsterPairKey(selection.pair)" class="min-w-0 rounded-lg border border-default bg-elevated/20 p-3">
            <div class="mb-3 flex items-center justify-between gap-3">
                <span class="text-xs font-medium text-muted">{{ t('holsters.selected_pair') }}</span>
                <slot name="remove" :pair="selection.pair" />
            </div>
            <HolsterPairPanel v-if="(selection.available || !$slots.remove) && (selection.prepop || selection.refill)"
                :prepop="selection.prepop" :refills="selection.refill ? [selection.refill] : []" compact />
            <p v-if="!selection.available" class="text-sm text-warning">
                {{ $slots.remove ? t('holsters.unavailable_pair') : t('holsters.saved_unavailable', {
                    ids: [!selection.prepop && selection.pair.prepop_id, !selection.refill && selection.pair.refill_id].filter(Boolean).map(id => '#' + id).join(', '),
                }) }}
            </p>
        </li>
    </ul>
</template>
