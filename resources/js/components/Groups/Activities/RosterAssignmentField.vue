<script setup lang="ts">
import { computed, inject } from 'vue'
import { useI18n } from 'vue-i18n'
import { openAssignmentPicker, type AssignmentPickerField } from './rosterAssignmentPicker'
import RosterAssignmentFieldRow from './RosterAssignmentFieldRow.vue'

const props = defineProps<AssignmentPickerField & { slideover?: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [value: string | string[] | undefined] }>()
const openPicker = inject(openAssignmentPicker)
const { t } = useI18n()
const icons: Record<string, string> = {
    character_classes: 'i-lucide-shield-plus',
    raid_positions: 'i-lucide-users',
    phantom_jobs: 'i-lucide-venetian-mask',
    bozja_holsters: 'i-lucide-backpack',
    party: 'i-lucide-group',
}
const icon = computed(() => icons[props.source ?? ''] ?? 'i-lucide-list-filter')
const summary = computed(() => {
    const values = Array.isArray(props.modelValue) ? props.modelValue : [props.modelValue]
    return props.items?.filter(item => values.includes(item.value)).map(item => item.label).join(', ')
        || t('groups.activities.management.queue.filter_any')
})

function open(trigger: HTMLElement) {
    openPicker?.({ kind: 'options', field: props, select: value => emit('update:modelValue', value), trigger })
}
</script>

<template>
    <slot v-if="slideover && $slots.default" :rowLabel="label" />
    <RosterAssignmentFieldRow v-else-if="slideover" :icon="icon" :label="label" :value="summary" :disabled="disabled" @open="open" />
    <UFormField v-else :label="label">
        <slot>
            <USelectMenu :model-value="typeof modelValue === 'string' || Array.isArray(modelValue) ? modelValue : undefined"
                :items="items ?? []" :multiple="multiple" :disabled="disabled" value-key="value" label-key="label" size="lg"
                class="w-full" variant="outline"
                :placeholder="t('groups.activities.management.queue.filter_any')" :aria-label="label"
                @update:model-value="value => $emit('update:modelValue', value)">
                <template #item-label="{ item }">
                    <span class="flex min-w-0 items-center gap-2">
                        <span class="min-w-0 wrap-anywhere">{{ item.label }}</span>
                        <UIcon v-if="item.isFavorite" name="mdi:heart" class="size-4 shrink-0 text-red-500" />
                    </span>
                </template>
            </USelectMenu>
        </slot>
    </UFormField>
</template>
