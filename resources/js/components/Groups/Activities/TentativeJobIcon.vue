<script setup lang="ts">
defineProps<{ icon?: string | null; label: string }>()
</script>

<template>
    <span role="img" :aria-label="label" :title="label" class="relative inline-grid shrink-0 place-items-center">
        <img v-if="icon" :src="icon" alt="" draggable="false" class="size-full object-contain" />
        <UIcon v-else name="i-lucide-venetian-mask" class="size-4/5 text-toned" />
        <span aria-hidden="true" class="absolute -end-0.5 -top-0.5 grid size-[0.85em] place-items-center rounded-full bg-orange-300 font-bold text-orange-950 ring-1 ring-orange-950/50">
            <span class="text-[0.7em] leading-none">?</span>
        </span>
    </span>
</template>
