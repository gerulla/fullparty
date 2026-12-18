<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'
import type { ProfileAchievement } from '@/Types/Profile'

defineProps<{ awardKey: string; award: ProfileAchievement }>()
const { t } = useI18n()
const { formatDateOnly } = useDateTimeFormat()
const illustrated = ['reliable-raider', 'party-starter', 'helping-hand']
const icons: Record<string, string> = { 'tower-regular': 'i-lucide-castle', 'delubrum-veteran': 'i-lucide-swords', 'familiar-faces': 'i-lucide-users-round' }
</script>

<template>
    <div class="flex h-full flex-col justify-between gap-3 rounded-xl bg-elevation-1 p-4 shadow-sm dark:bg-elevation-3">
        <div class="flex items-center gap-3">
            <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-brand-100 text-brand-700 dark:bg-brand-400/15 dark:text-brand-200">
                <img v-if="illustrated.includes(awardKey)" :src="'/images/profile-achievements/' + awardKey + '.webp'" alt="" class="size-11 object-contain" />
                <UIcon v-else :name="icons[awardKey]" class="size-6" />
            </span>
            <div>
                <p class="text-xs font-medium text-muted">{{ t('profile.types.' + award.type) }}</p>
                <h3 class="font-semibold text-highlighted">{{ t('profile.awards.' + awardKey + '.title') }}</h3>
            </div>
        </div>
        <p class="flex-1 text-sm leading-snug text-default">{{ t('profile.awards.' + awardKey + '.goal') }}</p>
        <p v-if="award.earned_on" class="flex min-h-5 items-center gap-1.5 text-xs font-medium text-brand-700 dark:text-brand-300">
            <UIcon name="i-lucide-badge-check" class="size-4" />{{ t('profile.earned', { date: formatDateOnly(award.earned_on, { dateStyle: 'medium' }) }) }}
        </p>
        <div v-else class="flex min-h-5 items-center gap-3">
            <UProgress :model-value="award.current" :max="award.target" :aria-label="t('profile.awards.' + awardKey + '.title')" color="brand" size="xs" class="flex-1" />
            <span class="text-xs text-muted tabular-nums">{{ award.current }} / {{ award.target }}</span>
        </div>
    </div>
</template>
