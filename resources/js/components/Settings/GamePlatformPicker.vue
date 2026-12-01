<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { PlayerPlatform } from '@/Types/Settings'
import windowsLogo from '@/assets/platforms/windows.svg'
import appleLogo from '@/assets/platforms/apple.svg'
import playstationLogo from '@/assets/platforms/playstation.svg'
import steamLogo from '@/assets/platforms/steam.svg'
import xboxLogo from '@/assets/platforms/xbox.svg'
import switchLogo from '@/assets/platforms/nintendo-switch.svg'

const model = defineModel<PlayerPlatform[]>({ required: true })
const { t } = useI18n()
const options = [
    { value: 'pc', label: 'Windows', logo: windowsLogo },
    { value: 'mac', label: 'Mac', logo: appleLogo },
    { value: 'ps5', label: 'PS5 / PS4', logo: playstationLogo },
    { value: 'steam', label: 'Steam', logo: steamLogo },
    { value: 'xbox', label: 'Xbox Series X|S', logo: xboxLogo },
    { value: 'switch', label: 'Nintendo Switch 2', logo: switchLogo },
] satisfies { value: PlayerPlatform; label: string; logo: string }[]
</script>

<template>
    <fieldset class="grid grid-cols-2 gap-2.5">
        <legend class="sr-only">{{ t('dashboard.onboarding_v2.platforms.title') }}</legend>
        <label v-for="option in options" :key="option.value" class="relative flex min-w-0 cursor-pointer flex-col items-center justify-center gap-2.5 rounded-xl px-2 py-3.5 text-center ring-1 transition-colors has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand-400 sm:py-4"
            :class="model.includes(option.value) ? 'bg-brand-50 text-brand-800 ring-brand-500 dark:bg-brand-400/15 dark:text-brand-200 dark:ring-brand-400' : 'bg-elevation-1 text-default ring-muted hover:bg-elevation-2 dark:bg-elevation-4 dark:hover:bg-elevation-5'">
            <input v-model="model" type="checkbox" :value="option.value" class="sr-only" />
            <span aria-hidden="true" class="size-8 shrink-0 bg-current mask-contain mask-center mask-no-repeat sm:size-9"
                :style='{ maskImage: `url("${option.logo}")` }' />
            <span class="text-sm leading-tight font-semibold">{{ option.label }}</span>
            <span aria-hidden="true" class="absolute end-2.5 top-2.5 grid size-4 place-items-center rounded-full"
                :class="model.includes(option.value) ? 'bg-brand-700 text-white dark:bg-brand-400 dark:text-black' : 'ring-1 ring-accented'">
                <UIcon v-if="model.includes(option.value)" name="i-lucide-check" class="size-3" />
            </span>
        </label>
    </fieldset>
</template>
