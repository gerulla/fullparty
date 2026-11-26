<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { RunVerificationStatus } from '@/Types/Characters'

defineProps<{ status: RunVerificationStatus }>()
const { t } = useI18n()
const appearances = {
    valid: { color: 'success', icon: 'i-lucide-shield-check' },
    pending: { color: 'warning', icon: 'i-lucide-clock' },
    invalid: { color: 'neutral', icon: 'i-lucide-shield-minus' },
} as const
</script>

<template>
    <UBadge :icon="appearances[status].icon" :color="appearances[status].color" variant="subtle" size="xs"
        class="max-w-full justify-self-start rounded-md whitespace-normal" :label="t('characters.participation.' + status)" />
</template>
