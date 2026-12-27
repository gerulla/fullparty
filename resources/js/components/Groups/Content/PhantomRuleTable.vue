<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { PhantomCompositionRulePlaceholder, PhantomJobOption } from '@/Types/PhantomComposition'
import type { PhantomRuleFolders } from '@/composables/usePhantomRuleFolders'
import { usePhantomRulePresentation } from '@/composables/usePhantomRulePresentation'
import PhantomRuleFields from './PhantomRuleFields.vue'
import PhantomRuleFolderBar from './PhantomRuleFolderBar.vue'
import PhantomRuleLabel from './PhantomRuleLabel.vue'

const props = defineProps<{
    folders: PhantomRuleFolders
    phantomJobs: PhantomJobOption[]
    disabled?: boolean
    newRuleId: number | null
}>()
const expanded = defineModel<Record<string, boolean>>('expanded', { required: true })
const emit = defineEmits<{
    add: [section: number]
    update: [rule: PhantomCompositionRulePlaceholder]
    duplicate: [rule: PhantomCompositionRulePlaceholder]
    remove: [id: number]
}>()
const { t } = useI18n()
const k = 'groups.index.content.forked_tower_blood.compositions.editor.'
const { comparisonOptions, severityOptions, severityDisplay, targetJobLabel, ruleScopeSummary } = usePhantomRulePresentation(() => props.phantomJobs)

function severityItems(rule: PhantomCompositionRulePlaceholder) {
    return severityOptions.value.map(option => ({
        ...option, onSelect: () => emit('update', { ...rule, severity: option.value }),
    }))
}
</script>

<template>
    <div class="overflow-x-auto rounded-lg border border-default" @dragend="folders.clearDrag">
        <table class="w-full min-w-[61rem] text-left text-sm">
            <thead class="text-muted">
                <tr class="whitespace-nowrap [&>th]:px-2 [&>th]:py-3 [&>th]:font-medium">
                    <th class="w-12" />
                    <th class="w-9 text-center">#</th>
                    <th class="w-10" />
                    <th>{{ t(k + 'fields.rule_label') }}</th>
                    <th class="w-44">{{ t(k + 'fields.severity') }}</th>
                    <th>{{ t(k + 'fields.target_job') }}</th>
                    <th class="w-40">{{ t(k + 'fields.comparison') }}</th>
                    <th class="w-32 text-right">{{ t(k + 'fields.target_count') }}</th>
                    <th class="w-24" />
                </tr>
            </thead>
            <tbody v-for="section in folders.sections" :key="section.id" class="divide-y divide-default border-t border-default">
                <tr v-if="folders.hasFolders">
                    <th colspan="9" scope="rowgroup" class="p-0 font-normal">
                        <PhantomRuleFolderBar :section="section" :folders="folders" :disabled="disabled" @add="emit('add', $event)" />
                    </th>
                </tr>
                <template v-if="!section.collapsed">
                    <tr v-if="!section.rules.length" :class="folders.dropClass(section.id)"
                        @dragover="folders.over($event, section.id)" @drop.prevent="folders.drop">
                        <td colspan="9" class="px-4 py-4 text-center text-sm text-muted">{{ t(k + 'folders.empty') }}</td>
                    </tr>
                    <template v-for="(rule, index) in section.rules" :key="rule.id">
                        <tr class="[&>td]:px-2 [&>td]:py-2.5" :class="folders.dropClass(section.id, rule.id)"
                            @dragover="folders.over($event, section.id, rule.id)" @drop.prevent="folders.drop">
                            <td>
                                <UButton color="neutral" variant="ghost" icon="i-lucide-grip-vertical" :disabled="disabled"
                                    class="cursor-grab rounded-md active:cursor-grabbing" :aria-label="t(k + 'drag_rule')"
                                    draggable="true" @dragstart.stop="folders.start($event, 'rule', rule.id)" />
                            </td>
                            <td class="text-center text-xs font-semibold tabular-nums text-muted">{{ index + 1 }}</td>
                            <td>
                                <UButton color="neutral" variant="ghost" class="rounded-md" :aria-expanded="!!expanded[rule.id]"
                                    :icon="expanded[rule.id] ? 'i-lucide-chevron-down' : 'i-lucide-chevron-right'"
                                    :aria-label="t(k + (expanded[rule.id] ? 'collapse_rule' : 'expand_rule'))"
                                    @click="expanded = { ...expanded, [rule.id]: !expanded[rule.id] }" />
                            </td>
                            <td class="min-w-48 max-w-80">
                                <PhantomRuleLabel :label="rule.label" :disabled="disabled" @rename="emit('update', { ...rule, label: $event })" />
                                <p class="truncate text-xs text-muted">{{ ruleScopeSummary(rule).title }}</p>
                            </td>
                            <td>
                                <UDropdownMenu :items="severityItems(rule)" :content="{ align: 'start', class: 'w-44' }">
                                    <UButton :color="severityDisplay(rule.severity).color" variant="subtle" :disabled="disabled"
                                        :icon="severityDisplay(rule.severity).icon" trailing-icon="i-lucide-chevron-down"
                                        :label="severityDisplay(rule.severity).label" class="w-full justify-between rounded-md" />
                                </UDropdownMenu>
                            </td>
                            <td class="whitespace-nowrap font-medium">{{ targetJobLabel(rule.target_id) }}</td>
                            <td>
                                <USelect :model-value="rule.comparison" :items="comparisonOptions" value-key="value" class="w-full"
                                    :disabled="disabled" :ui="{ base: 'rounded-md' }" @update:model-value="emit('update', { ...rule, comparison: $event })" />
                            </td>
                            <td class="text-right">
                                <UInput :model-value="rule.target_count" type="number" :min="0" :max="48" :disabled="disabled"
                                    class="w-24" :ui="{ base: 'rounded-md text-right font-mono' }" @update:model-value="emit('update', { ...rule, target_count: Number($event) })" />
                            </td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <UDropdownMenu v-if="folders.hasFolders" :items="folders.ruleActions(rule.id)">
                                        <UButton color="neutral" variant="ghost" icon="i-lucide-folder-input" :aria-label="t(k + 'folders.move')"
                                            class="rounded-md" :disabled="disabled" />
                                    </UDropdownMenu>
                                    <UButton color="neutral" variant="ghost" icon="i-lucide-copy" :aria-label="t(k + 'duplicate_rule')"
                                        class="rounded-md" :disabled="disabled" @click="emit('duplicate', rule)" />
                                    <UButton color="error" variant="ghost" icon="i-lucide-trash-2" :aria-label="t(k + 'remove_rule')"
                                        class="rounded-md" :disabled="disabled" @click="emit('remove', rule.id)" />
                                </div>
                            </td>
                        </tr>
                        <tr v-if="expanded[rule.id]" @dragover="folders.over($event, section.id, rule.id)" @drop.prevent="folders.drop">
                            <td colspan="9" class="p-4">
                                <PhantomRuleFields :rule="rule" :phantom-jobs="phantomJobs" :disabled="disabled"
                                    :initially-editing="newRuleId === rule.id" @update="emit('update', $event)" />
                            </td>
                        </tr>
                    </template>
                </template>
            </tbody>
        </table>
    </div>
</template>
