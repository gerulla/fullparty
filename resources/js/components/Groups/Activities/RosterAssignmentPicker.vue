<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import TentativePhantomJobPicker from './TentativePhantomJobPicker.vue'
import ApplicationClassSelector from './ApplicationClassSelector.vue'
import ApplicationPhantomJobSelector from './ApplicationPhantomJobSelector.vue'
import type { AssignmentPickerField } from './rosterAssignmentPicker'

const props = defineProps<AssignmentPickerField>()
const emit = defineEmits<{ 'update:modelValue': [value: string | string[]] }>()
const { t } = useI18n()
const query = ref('')
const selected = computed(() => Array.isArray(props.modelValue) ? props.modelValue : typeof props.modelValue === 'string' ? [props.modelValue] : [])
const pairedCards = computed(() => props.source === 'party' || props.source === 'raid_positions')
const jobPicker = computed(() => {
    if (props.source === 'character_classes') return ApplicationClassSelector
    if (props.source === 'phantom_jobs') return ApplicationPhantomJobSelector
    return null
})
const positions = ['mt', 'ot', 'h1', 'h2', 'm1', 'm2', 'r1', 'r2']
const positionIcons = ['i-lucide-shield', 'i-lucide-shield', 'i-lucide-heart-pulse', 'i-lucide-heart-pulse',
    'i-lucide-swords', 'i-lucide-swords', 'i-lucide-crosshair', 'i-lucide-sparkles']
const cards = computed(() => {
    const search = query.value.trim().toLocaleLowerCase()
    const result = (props.items ?? []).filter(item =>
        [item.label, item.meta?.shorthand, item.positionCode].some(text => text?.toLocaleLowerCase().includes(search)))
        .map(item => {
            const index = positions.indexOf(item.positionCode ?? '')
            return { ...item, order: index < 0 ? positions.length : index, code: positions[index]?.toUpperCase(),
                icon: positionIcons[index] ?? (props.source === 'party' ? 'i-lucide-users-round' : 'i-lucide-list') }
        })
    return props.source === 'raid_positions' ? result.sort((a, b) => a.order - b.order) : result
})
const jobOptions = computed(() => cards.value.map(item => ({
    key: item.value, label: { en: item.label }, meta: { ...item.meta, icon_url: item.meta?.icon_url || item.meta?.flaticon_url },
})))
const jobLabels = computed(() => Object.fromEntries(cards.value.map(item => [item.value, item.label])))
const favorites = computed(() => cards.value.filter(item => item.isFavorite).map(item => item.value))

function choose(value: string) {
    if (props.disabled) return
    if (!props.multiple) {
        emit('update:modelValue', value)
        return
    }
    emit('update:modelValue', selected.value.includes(value)
        ? selected.value.filter(key => key !== value)
        : [...selected.value, value])
}

function chooseJobs(value: unknown) {
    if (typeof value === 'string' || (Array.isArray(value) && value.every(key => typeof key === 'string'))) {
        emit('update:modelValue', value)
    }
}
</script>

<template>
    <div class="assignment-picker space-y-4">
        <UInput v-model="query" type="search" icon="i-lucide-search" class="w-full" size="lg"
            :aria-label="t('navigation.topbar.search')" :placeholder="t('navigation.topbar.search')" :ui="{ base: 'rounded-lg' }" />
        <TentativePhantomJobPicker v-if="allowTentative" :items="cards" :model-value="modelValue" :disabled="disabled"
            @choose="chooseJobs" />
        <p v-else-if="!cards.length" role="status" class="py-5 text-center text-sm text-muted">{{ t('general.no_results') }}</p>
        <component v-else-if="jobPicker" :is="jobPicker" embedded :label="label" :model-value="modelValue" :multiple="multiple"
            :disabled="disabled" :options="jobOptions" :option-labels="jobLabels" :favorite-option-keys="favorites" @update:model-value="chooseJobs" />
        <div v-else role="group" :aria-label="label" class="grid gap-2.5" :class="{ 'grid-cols-2': pairedCards }">
            <button v-for="item in cards" :key="item.value" type="button" :disabled="disabled"
                :aria-pressed="selected.includes(item.value)"
                class="relative flex min-h-12 items-center gap-2.5 rounded-xl border py-3 ps-3 pe-8 text-start transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                :class="selected.includes(item.value) ? 'border-primary bg-primary/8' : 'border-default hover:bg-elevated'" @click="choose(item.value)">
                <UIcon v-if="pairedCards" :name="item.icon" aria-hidden="true" class="size-5 shrink-0" :class="selected.includes(item.value) ? 'text-primary' : 'text-muted'" />
                <span class="min-w-0 wrap-anywhere">
                    <span v-if="item.code" class="block text-base font-semibold leading-tight text-highlighted">{{ item.code }}</span>
                    <span :class="item.code ? 'mt-1 block text-xs leading-snug text-toned' : 'text-sm font-semibold text-highlighted'">{{ item.label }}</span>
                </span>
                <span aria-hidden="true" class="absolute end-2.5 top-3 grid size-4 place-items-center" :class="[
                    multiple ? 'rounded' : 'rounded-full', selected.includes(item.value) ? 'bg-primary text-inverted' : 'border border-accented',
                ]"><UIcon v-if="selected.includes(item.value)" name="i-lucide-check" class="size-3" /></span>
            </button>
        </div>
    </div>
</template>
