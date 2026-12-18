<script setup lang="ts">
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'

defineProps<{
    label: string
    description: string
    icon: string
    trailingIcon?: string
    unavailable?: boolean
    disabled?: boolean
    loading?: boolean
    destructive?: boolean
}>()
const { t } = useI18n()
const descriptionId = useId()
</script>

<template>
    <UButton :color="destructive ? 'error' : 'neutral'" variant="ghost" :icon="icon" :loading="loading"
        :aria-label="label" :aria-describedby="descriptionId" :disabled="disabled || unavailable"
        class="w-full justify-start gap-3 rounded-none px-2.5 py-3 text-start focus-visible:rounded-md" :ui="{ leadingIcon: 'size-5 shrink-0' }">
        <span class="min-w-0 flex-1">
            <span class="block text-sm leading-5 font-semibold">{{ label }}</span>
            <span :id="descriptionId" class="mt-0.5 block text-xs leading-5 font-normal text-muted sm:text-sm">{{ description }}</span>
        </span>
        <span v-if="unavailable" class="shrink-0 rounded-md bg-elevated px-2 py-1 text-xs text-toned">
            {{ t('groups.activities.management.operations.unavailable') }}
        </span>
        <UIcon v-else :name="trailingIcon ?? 'i-lucide-chevron-right'" class="size-4 shrink-0" />
    </UButton>
</template>
