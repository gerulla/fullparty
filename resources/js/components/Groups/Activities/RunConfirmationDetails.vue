<script setup lang="ts">
defineProps<{ items: { icon: string; title: string; description: string }[] }>()
</script>

<template>
    <dl class="divide-y divide-default">
        <div v-for="item in items" :key="item.title" class="grid grid-cols-[2rem_1fr] gap-x-3 gap-y-1 py-3.5 first:pt-0 last:pb-0">
            <dt class="col-span-2 grid grid-cols-subgrid items-center text-sm font-semibold text-highlighted">
                <span class="flex size-8 items-center justify-center rounded-lg bg-elevated text-toned">
                    <UIcon :name="item.icon" class="size-4" />
                </span>
                {{ item.title }}
            </dt>
            <dd class="col-start-2 text-sm leading-relaxed text-toned">{{ item.description }}</dd>
        </div>
    </dl>
</template>
