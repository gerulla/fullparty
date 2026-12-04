<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const props = defineProps<{ panelId: string; bottomSheet: boolean; inEditor?: boolean }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useI18n()

function returnToFilters(event: Event) {
    event.preventDefault()
    document.getElementById(props.panelId + '-trigger')?.focus({ preventScroll: true })
}
</script>

<template>
    <USlideover v-if="bottomSheet" v-model:open="open" side="bottom" :title="t('groups.activities.management.queue.filters')"
        :content="{ id: panelId, onCloseAutoFocus: returnToFilters }"
        :ui="{
            content: 'mx-auto max-h-[90dvh] w-full max-w-2xl rounded-t-2xl bg-elevation-1 shadow-xl dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]',
            header: 'shrink-0 px-5 py-4', title: 'text-lg font-semibold tracking-tight', close: 'rounded-lg',
            body: '@container min-h-0 space-y-4 overflow-y-auto overscroll-contain p-5',
            footer: 'shrink-0 px-5 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]',
        }">
        <template #body><slot /></template>
        <template #footer>
            <UButton class="w-full justify-center rounded-lg" size="lg" :label="t('groups.activities.management.assignment_sheet.done')" @click="open = false" />
        </template>
    </USlideover>
    <UCollapsible v-else-if="inEditor" :id="panelId" :open="open" :ui="{ content: 'motion-reduce:animate-none!' }">
        <template #content>
            <div class="px-4 pt-4">
                <div class="@container space-y-4 rounded-xl bg-elevation-2 p-3.5 dark:bg-elevation-3"><slot /></div>
            </div>
        </template>
    </UCollapsible>
    <div v-else-if="open" :id="panelId" class="mx-4 my-4 max-h-[min(45dvh,28rem)] shrink-0 space-y-4 overflow-y-auto border-t border-default pr-1 pt-4">
        <slot />
    </div>
</template>
