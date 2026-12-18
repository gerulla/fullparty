<script setup lang="ts">
import { useI18n } from 'vue-i18n'

defineProps<{ count: number }>()
const { t } = useI18n()
</script>

<template>
    <div class="space-y-1.5">
        <span class="text-sm font-medium text-default">{{ t('characters.participation.progress', { count }) }}</span>
        <UProgress :model-value="count" :max="3" size="sm" color="brand"
            :aria-label="t('characters.participation.progress', { count })" />
    </div>
</template>
