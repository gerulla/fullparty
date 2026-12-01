<script setup lang="ts">
import { DialogDescription, DialogTitle } from 'reka-ui'
import { useI18n } from 'vue-i18n'
import partyIllustration from '@/assets/onboarding/welcome-party.webp'

const { t } = useI18n()
const prefix = 'dashboard.onboarding_v2.welcome.'
</script>

<template>
    <img :src="partyIllustration" alt="" width="1120" height="560" fetchpriority="high"
        class="aspect-2/1 max-h-[32dvh] w-full object-cover object-center" />
    <div class="px-5 pt-5 sm:px-7 sm:pt-6">
        <DialogTitle class="text-balance text-[1.75rem] leading-tight font-bold tracking-tight text-highlighted sm:text-[2rem]">
            {{ t(prefix + 'title') }}
        </DialogTitle>
        <DialogDescription class="mt-2 text-pretty text-[0.9375rem] leading-relaxed text-default">
            {{ t(prefix + 'hint') }}
        </DialogDescription>

    </div>
</template>
