<script setup lang="ts">
defineProps<{ title: string; splitOnTablet?: boolean }>()
</script>

<template>
    <section class="min-w-0 rounded-xl bg-elevation-1 p-3 ring-1 ring-inset ring-default sm:p-4 dark:bg-elevation-2">
        <h2 class="px-2 pb-3 text-lg font-semibold tracking-tight text-highlighted">{{ title }}</h2>
        <div class="grid gap-x-4 [&>*]:border-t [&>*]:border-default"
            :class="{ '@2xl:grid-cols-2 @5xl:grid-cols-1': splitOnTablet }">
            <slot />
        </div>
    </section>
</template>
