<script setup lang="ts">
import type { HolsterPairOption, HolsterPairSelection, HolsterPairValue } from '@/Types/ActivityHolsters'
import { useI18n } from 'vue-i18n'
import { computed, inject } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useHolsterPairPlanner } from '@/composables/useHolsterPairPlanner'
import HolsterSelectionList from '@/components/Shared/Holsters/HolsterSelectionList.vue'
import HolsterPickerContent from './HolsterPickerContent.vue'
import { openAssignmentPicker } from './rosterAssignmentPicker'
import RosterAssignmentFieldRow from './RosterAssignmentFieldRow.vue'

const props = defineProps<{ modelValue: unknown; options: HolsterPairOption[]; multiple?: boolean; disabled?: boolean; allowedPairs?: HolsterPairValue[]; allowAny?: boolean; block?: boolean; rowLabel?: string }>()
const emit = defineEmits<{ 'update:modelValue': [value: HolsterPairSelection] }>()
const { t, locale } = useI18n()
const page = usePage()
const planner = useHolsterPairPlanner(props, () => locale.value, () => String(page.props.locale?.fallback ?? 'en'), value => emit('update:modelValue', value))
const openPicker = inject(openAssignmentPicker, null)
const selectionLabel = computed(() => planner.selectedLoadouts.value.map(({ prepop, refill }) =>
    [prepop?.name, refill?.name].filter(Boolean).join(' + ')).filter(Boolean).join(', ') || t('holsters.choose_pairs'))

function openRow(trigger: HTMLElement) {
    if (!props.rowLabel || !openPicker || props.disabled) return
    planner.show()
    openPicker({
        kind: 'holster', trigger, planner,
        field: { label: props.rowLabel, multiple: props.multiple, get disabled() { return props.disabled } },
    })
}
</script>

<template>
    <div :class="{ 'space-y-3': !rowLabel }" class="dark:[--ui-primary:var(--color-brand-400)]">
        <RosterAssignmentFieldRow v-if="rowLabel" icon="i-lucide-backpack" :label="rowLabel" :value="selectionLabel" :disabled="disabled" @open="openRow" />
        <HolsterSelectionList v-else :any-selected="planner.selectedAny.value" :selections="planner.selectedLoadouts.value">
            <template #remove-any>
                <UButton color="neutral" variant="ghost" size="xs" icon="i-lucide-x" :aria-label="t('holsters.remove_pair')" :disabled="disabled" @click="planner.removeAny" />
            </template>
            <template #remove="{ pair }">
                <UButton color="neutral" variant="ghost" size="xs" icon="i-lucide-x" :aria-label="t('holsters.remove_pair')" :disabled="disabled" @click="planner.remove(pair)" />
            </template>
        </HolsterSelectionList>
        <UButton v-if="!rowLabel" color="neutral" variant="outline" :block="block" icon="i-lucide-backpack" :label="t(planner.selectedAny.value || planner.selectedLoadouts.value.length ? 'holsters.change_selection' : 'holsters.choose_pairs')" :disabled="disabled" @click="planner.show" />
        <UModal v-if="!rowLabel" v-model:open="planner.open.value" :title="t('holsters.choose_pairs')"
            :description="t(multiple ? 'holsters.choose_multiple_hint' : 'holsters.choose_single_hint')"
            :ui="{ content: 'sm:max-w-4xl dark:[--ui-primary:var(--color-brand-400)]', body: 'flex min-h-0 flex-col overflow-hidden p-0 sm:p-0' }">
            <template #body>
                <HolsterPickerContent :planner="planner" :multiple="multiple" :disabled="disabled" @close="planner.open.value = false" />
            </template>
        </UModal>
    </div>
</template>
