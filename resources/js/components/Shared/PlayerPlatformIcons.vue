<script setup lang="ts">
import { computed } from 'vue'
import type { PlayerPlatform } from '@/Types/Settings'
import { playerPlatforms } from '@/utils/playerPlatforms'

const props = defineProps<{ platforms?: PlayerPlatform[] | null }>()
const selected = computed(() => playerPlatforms.filter(({ value }) => props.platforms?.includes(value)))
</script>

<template>
    <span v-if="selected.length" class="inline-flex max-w-full flex-wrap items-center gap-2 text-base text-toned">
        <span v-for="platform in selected" :key="platform.value" role="img"
            :aria-label="platform.label" :title="platform.label"
            class="size-[1em] shrink-0 bg-current mask-contain mask-center mask-no-repeat"
            :style='{ maskImage: `url("${platform.logo}")` }' />
    </span>
</template>
