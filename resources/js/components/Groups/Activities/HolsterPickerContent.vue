<script setup lang="ts">
import { computed, provide, ref, useId } from 'vue'
import { formFieldInjectionKey, inputIdInjectionKey } from '@nuxt/ui/composables/useFormField'
import { useI18n } from 'vue-i18n'
import type { HolsterPairValue } from '@/Types/ActivityHolsters'
import type { HolsterPairPlanner } from '@/Types/HolsterPlanner'
import { holsterPairKey } from '@/utils/holsterPlanner'
import HolsterPairPanel from '@/components/Shared/Holsters/HolsterPairPanel.vue'

const props = defineProps<{ planner: HolsterPairPlanner; disabled?: boolean; embedded?: boolean; multiple?: boolean }>()
const emit = defineEmits<{ close: [] }>()
const { t } = useI18n()
const selectorId = useId()
// Each picker control needs its own ID, even inside an application form field.
provide(formFieldInjectionKey, undefined)
provide(inputIdInjectionKey, ref<string>())
const selectedKeys = computed(() => new Set(props.planner.validDraft.value.map(holsterPairKey)))
const loadouts = computed(() => props.planner.filteredGroups.value.flatMap(({ prepop, refills, standalone }) => {
    const choices = standalone ? [null] : refills
    return choices.map(refill => {
        const pair = { prepop_id: String(prepop.id), refill_id: String(refill?.id ?? '') }
        return { key: holsterPairKey(pair), pair, prepop, refill }
    })
}))

function toggleCard(event: MouseEvent, selection: HolsterPairValue) {
    if (props.disabled || event.defaultPrevented || !(event.target instanceof Element)) return
    if (event.target.closest('button, a, input, select, textarea, label, summary, [role="button"], [role="checkbox"], [contenteditable]')) return

    props.planner.toggle(selection)
}

function confirm() {
    if (props.disabled) return
    props.planner.confirm()
    emit('close')
}
</script>

<template>
    <div class="flex min-h-0 flex-col" :class="{ 'h-full': embedded }">
        <div class="shrink-0" :class="embedded ? 'px-5 pb-3 sm:px-7' : 'border-b border-default p-4'">
            <p v-if="embedded" class="mb-3 text-sm leading-5 text-toned">{{ t(multiple ? 'holsters.choose_multiple_hint' : 'holsters.choose_single_hint') }}</p>
            <USwitch
                v-if="planner.canSelectAny.value"
                :id="`${selectorId}-any`"
                class="mb-4 w-full"
                :model-value="planner.draftAny.value"
                :label="t('holsters.any')"
                :description="t('holsters.any_description')"
                :disabled="disabled"
                :ui="{ root: 'flex-row-reverse items-center justify-between', wrapper: 'ms-0 me-4 min-w-0 flex-1', container: 'shrink-0' }"
                @update:model-value="planner.toggleAny"
            />
            <UInput :id="`${selectorId}-search`" v-model="planner.query.value" type="search" icon="i-lucide-search" class="w-full"
                :size="embedded ? 'lg' : 'md'" :ui="embedded ? { base: 'rounded-lg' } : undefined"
                :placeholder="t('holsters.search')" :aria-label="t('holsters.search')" />
        </div>
        <div class="min-h-0 overflow-y-auto overscroll-contain touch-pan-y touch-pinch-zoom"
            :class="embedded ? 'flex-1 px-5 pb-5 sm:px-7' : 'max-h-[60dvh] p-4 sm:p-5'">
            <ul v-if="loadouts.length" class="grid grid-cols-1 gap-3">
                <li
                    v-for="loadout in loadouts"
                    :key="loadout.key"
                    class="min-w-0 border p-3 transition-colors"
                    :class="[
                        { 'rounded-xl': embedded },
                        selectedKeys.has(loadout.key) ? 'border-primary bg-primary/5' : 'border-default bg-elevated/20',
                        { 'cursor-pointer': !disabled },
                    ]"
                    @click="toggleCard($event, loadout.pair)"
                >
                    <UCheckbox
                        :id="`${selectorId}-pair-${loadout.key}`"
                        class="mb-3"
                        :model-value="selectedKeys.has(loadout.key)"
                        :disabled="disabled"
                        :ui="{ root: 'flex-row-reverse items-center justify-between', label: 'text-xs font-medium text-muted' }"
                        @update:model-value="planner.toggle(loadout.pair)"
                    >
                        <template #label>
                            {{ t(loadout.refill ? 'holsters.paired_loadout' : 'holsters.standalone') }}
                            <span class="sr-only">{{ loadout.prepop.name }}<template v-if="loadout.refill"> · {{ loadout.refill.name }}</template></span>
                        </template>
                    </UCheckbox>
                    <HolsterPairPanel :prepop="loadout.prepop" :refills="loadout.refill ? [loadout.refill] : []" compact
                        :class="{ 'holster-picker-pair': embedded && loadout.refill }" />
                </li>
            </ul>
            <p v-else class="py-8 text-center text-sm text-muted">{{ t('holsters.no_results') }}</p>
        </div>
        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-default p-4"
            :class="{ 'px-5 pb-[max(1rem,env(safe-area-inset-bottom))] sm:px-7': embedded }">
            <p class="text-sm text-toned" aria-live="polite">{{ planner.draftAny.value ? t('holsters.any') : t('holsters.selected_count', selectedKeys.size) }}</p>
            <div class="flex gap-2">
                <UButton v-if="!embedded" color="neutral" variant="outline" :label="t('general.cancel')" @click="$emit('close')" />
                <UButton icon="i-lucide-check" :size="embedded ? 'lg' : 'md'" :class="{ 'min-h-11 rounded-lg': embedded }"
                    :label="t('holsters.use_selection')" :disabled="disabled" @click="confirm" />
            </div>
        </footer>
    </div>
</template>

<style scoped>
.holster-picker-pair {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr));
}
</style>
