<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { CircleAlert } from 'lucide-vue-next'

const { t } = useI18n()
const open = ref(false)
</script>

<template>
    <UPopover v-model:open="open">
        <UButton color="warning" variant="ghost" size="sm"
            class="rounded-full" :aria-label="t('external_runs.credit')"
            @pointerenter="event => { if (event.pointerType === 'mouse') open = true }"
            @pointerleave="event => { if (event.pointerType === 'mouse') open = false }">
            <CircleAlert :size="18" aria-hidden="true" />
        </UButton>
        <template #content><p class="max-w-72 p-3 text-sm text-default">{{ t('external_runs.credit') }}</p></template>
    </UPopover>
</template>
