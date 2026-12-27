<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PhantomRuleSection } from '@/Types/PhantomComposition'
import type { PhantomRuleFolders } from '@/composables/usePhantomRuleFolders'
import PhantomRuleLabel from './PhantomRuleLabel.vue'

const props = defineProps<{
    folders: PhantomRuleFolders
    section: PhantomRuleSection
    disabled?: boolean
    compact?: boolean
    filtering?: boolean
}>()
const emit = defineEmits<{ add: [section: number] }>()
const { t } = useI18n()
const k = 'groups.index.content.forked_tower_blood.compositions.editor.'
const actions = computed(() => {
    const { folders, section } = props
    const index = folders.sections.findIndex(item => item.id === section.id)
    return [[
        { label: t(k + 'inbox.move_up'), icon: 'i-lucide-arrow-up', disabled: index === 0, onSelect: () => folders.moveFolder(section.id, index - 1) },
        { label: t(k + 'inbox.move_down'), icon: 'i-lucide-arrow-down', disabled: index >= folders.sections.length - 2, onSelect: () => folders.moveFolder(section.id, index + 1) },
    ], [
        { label: t(k + 'folders.remove'), icon: 'i-lucide-folder-minus', color: 'error' as const, onSelect: () => folders.removeFolder(section.id) },
    ]]
})
</script>

<template>
    <div class="flex min-w-0 items-center gap-1 bg-elevation-2 py-1.5 text-sm dark:bg-elevation-3"
        :class="[compact ? 'rounded-md px-1' : 'px-3', folders.dropClass(section.id)]"
        @dragover.stop="folders.over($event, section.id)" @drop.stop.prevent="folders.drop" @dragend="folders.clearDrag">
        <UButton v-if="section.id && !compact" color="neutral" variant="ghost" icon="i-lucide-grip-vertical"
            :aria-label="t(k + 'folders.drag')" :disabled="disabled" class="cursor-grab rounded-md active:cursor-grabbing"
            draggable="true" @dragstart.stop="folders.start($event, 'folder', section.id)" />
        <button type="button" class="flex min-h-8 shrink-0 items-center gap-2 rounded-md px-1 hover:bg-elevation-3 focus-visible:outline-primary"
            :aria-expanded="!section.collapsed" :aria-label="section.name" :disabled="filtering" @click="folders.toggle(section.id)">
            <UIcon v-if="!filtering" :name="section.collapsed ? 'i-lucide-chevron-right' : 'i-lucide-chevron-down'" class="size-4 text-muted" />
            <UIcon :name="section.id ? (section.collapsed ? 'i-lucide-folder' : 'i-lucide-folder-open') : 'i-lucide-list'"
                class="size-4.5" :class="section.id ? 'text-primary' : 'text-muted'" />
        </button>
        <PhantomRuleLabel v-if="section.id" folder :label="section.name" :disabled="disabled"
            :initially-editing="folders.newFolder === section.id" class="max-w-md" @rename="folders.rename(section.id, $event)" />
        <span v-else class="min-w-0 break-words font-semibold">{{ section.name }}</span>
        <UBadge color="neutral" variant="soft" size="sm" class="ms-1 shrink-0 rounded-md tabular-nums">{{ section.rules.length }}</UBadge>
        <button type="button" tabindex="-1" aria-hidden="true" class="min-h-8 flex-1" :disabled="filtering" @click="folders.toggle(section.id)" />
        <UButton v-if="!compact" color="neutral" variant="ghost" size="sm" icon="i-lucide-plus" class="rounded-md"
            :title="t(k + 'add_rule')" :aria-label="t(k + 'add_rule')" :disabled="disabled" @click="emit('add', section.id)" />
        <UDropdownMenu v-if="section.id" :items="actions">
            <UButton color="neutral" variant="ghost" size="sm" icon="i-lucide-ellipsis" :aria-label="t(k + 'folders.actions')"
                :disabled="disabled" class="shrink-0 rounded-md" />
        </UDropdownMenu>
    </div>
</template>
