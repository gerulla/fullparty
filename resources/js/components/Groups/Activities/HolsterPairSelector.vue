<script setup lang="ts">
import type { HolsterPairOption, HolsterPairSelection, HolsterPairValue } from '@/Types/ActivityHolsters'
import { useI18n } from 'vue-i18n'
import { usePage } from '@inertiajs/vue3'
import { useHolsterPairPlanner } from '@/composables/useHolsterPairPlanner'
import HolsterSelectionList from '@/components/Shared/Holsters/HolsterSelectionList.vue'
import HolsterSelectMenu from './HolsterSelectMenu.vue'

const props = defineProps<{ modelValue: unknown; options: HolsterPairOption[]; multiple?: boolean; disabled?: boolean; allowedPairs?: HolsterPairValue[]; allowAny?: boolean; block?: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [value: HolsterPairSelection] }>()
const { t, locale } = useI18n()
const page = usePage()
const planner = useHolsterPairPlanner(props, () => locale.value, () => String(page.props.locale?.fallback ?? 'en'), value => emit('update:modelValue', value))
</script>

<template>
    <div class="space-y-3 dark:[--ui-primary:var(--color-brand-400)]">
        <HolsterSelectionList :any-selected="planner.selectedAny.value" :selections="planner.selectedLoadouts.value">
            <template #remove-any>
                <UButton color="neutral" variant="ghost" size="xs" icon="i-lucide-x" :aria-label="t('holsters.remove_pair')" :disabled="disabled" @click="planner.removeAny" />
            </template>
            <template #remove="{ pair }">
                <UButton color="neutral" variant="ghost" size="xs" icon="i-lucide-x" :aria-label="t('holsters.remove_pair')" :disabled="disabled" @click="planner.remove(pair)" />
            </template>
        </HolsterSelectionList>
        <UButton color="neutral" variant="outline" :block="block" icon="i-lucide-backpack" :label="t(planner.selectedAny.value || planner.selectedLoadouts.value.length ? 'holsters.change_selection' : 'holsters.choose_pairs')" :disabled="disabled" @click="planner.show" />
        <HolsterSelectMenu v-model:open="planner.open.value" v-model:query="planner.query.value" :groups="planner.filteredGroups.value" :selected="planner.validDraft.value" :multiple="multiple" :disabled="disabled" :allow-any="planner.canSelectAny.value" :any-selected="planner.draftAny.value" @toggle="planner.toggle" @toggle-any="planner.toggleAny" @confirm="planner.confirm" />
    </div>
</template>
