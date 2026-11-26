<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { QueueApplicationAnswerDisplayItem } from '@/Types/ActivityQueue'
import { preferredClassChips } from '@/utils/preferredClassChips'
import { translateCharacterClassName, translatePhantomJobName } from '@/utils/characterJobTranslations'

const props = defineProps<{
    source: 'character_classes' | 'phantom_jobs'
    label: string
    items: QueueApplicationAnswerDisplayItem[]
    completeRoles?: string[]
    fallbackValues?: string[]
    large?: boolean
}>()
const { t } = useI18n()
const className = (name: string) => translateCharacterClassName(t, { name }, name)
const chips = computed(() => preferredClassChips(props.items, props.completeRoles))
const count = computed(() => props.items.length || props.fallbackValues?.length || 0)
const fallback = computed(() => props.fallbackValues?.join(', ') || t('forms.no_answer'))
</script>

<template>
    <section v-if="source === 'character_classes'" class="space-y-2.5">
        <h3 class="font-medium" :class="large ? 'text-sm text-default' : 'text-xs text-muted'">{{ label }}</h3>
        <div class="flex flex-wrap gap-1.5">
            <UTooltip v-for="chip in chips" :key="chip.key" :disabled="!chip.omniKey"
                :text="chip.omniKey ? chip.classNames.map(className).join(', ') : undefined">
                <UBadge color="neutral" variant="outline" :size="large ? 'lg' : 'md'" :class="chip.border" class="max-w-full gap-1.5 rounded-md px-2 py-1 font-normal whitespace-normal"
                    :tabindex="chip.omniKey ? 0 : undefined">
                    <img v-if="chip.icon" :src="chip.icon" alt="" class="size-4 shrink-0 object-contain">
                    <span class="wrap-anywhere">{{ chip.omniKey ? t(`groups.activities.management.queue.modal.inspector.omni.${chip.omniKey}`) : className(chip.label) }}</span>
                </UBadge>
            </UTooltip>
            <span v-if="!chips.length" class="text-muted" :class="large ? 'text-base' : 'text-sm'">{{ fallback }}</span>
        </div>
    </section>
    <UCollapsible v-else :default-open="count > 0" class="border-y border-default" :class="large ? 'text-base' : 'text-sm'">
        <UButton color="neutral" variant="ghost" :size="large ? 'xl' : 'md'" class="group w-full justify-between py-3 text-start font-medium whitespace-normal">
            <span class="min-w-0 wrap-anywhere" :class="{ 'text-default': large }">{{ label }}</span>
            <span class="flex shrink-0 items-center gap-2">
                <UBadge color="neutral" variant="soft" :size="large ? 'md' : 'xs'" :label="String(count)" />
                <UIcon name="i-lucide-chevron-down" class="size-4 transition-transform group-data-[state=open]:rotate-180" />
            </span>
        </UButton>
        <template #content>
            <ul v-if="items.length" class="grid grid-cols-2 gap-x-4 gap-y-3 pb-4">
                <li v-for="item in items" :key="item.label" class="flex min-w-0 items-center gap-2">
                    <img v-if="item.transparent_icon_url || item.icon_url" :src="item.transparent_icon_url || item.icon_url || undefined" alt="" class="size-4 shrink-0 object-contain">
                    <span class="wrap-anywhere">{{ translatePhantomJobName(t, { name: item.label }, item.label) }}</span>
                </li>
            </ul>
            <p v-else class="pb-4 text-muted">{{ fallback }}</p>
        </template>
    </UCollapsible>
</template>
