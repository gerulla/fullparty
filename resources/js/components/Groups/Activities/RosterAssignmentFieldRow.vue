<script setup lang="ts">
defineProps<{ label: string; value: string; icon: string; disabled?: boolean }>()
defineEmits<{ open: [trigger: HTMLElement] }>()
</script>

<template>
    <button type="button" :disabled="disabled"
        class="flex min-h-14 w-full items-center gap-2.5 rounded-lg px-1.5 py-3 text-start hover:bg-elevated focus-visible:outline-2 focus-visible:outline-primary disabled:opacity-50"
        @click="$emit('open', $event.currentTarget as HTMLElement)">
        <UIcon :name="icon" class="size-5 shrink-0 text-muted" />
        <span class="min-w-0 flex-1 text-sm font-medium leading-snug text-highlighted">{{ label }}</span>
        <span class="max-w-[52%] text-end text-sm leading-snug wrap-anywhere text-toned">{{ value }}</span>
        <UIcon name="i-lucide-chevron-right" class="size-4 shrink-0 text-muted" />
    </button>
</template>
