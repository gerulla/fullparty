<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ParticipationWeeks } from '@/Types/Profile'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'
const props = defineProps<{ weeks?: ParticipationWeeks }>()
const { t } = useI18n()
const { formatDateOnly } = useDateTimeFormat()
const peak = computed(() => Math.max(1, ...(props.weeks ?? []).map(week => week.count)))
const date = (value: string) => formatDateOnly(value, { month: 'short', day: 'numeric' })
</script>

<template>
    <section class="profile-panel rounded-2xl bg-elevation-1 p-4 shadow-sm dark:bg-elevation-3 sm:p-6">
        <h2 class="text-xl font-semibold tracking-tight text-highlighted">{{ t('profile.weekly') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ t('profile.weekly_hint') }}</p>
        <USkeleton v-if="!weeks" class="mt-5 h-28 w-full rounded-lg" />
        <template v-else>
            <ol class="mt-5 flex h-32 items-end gap-1 border-b border-muted px-1 sm:gap-3">
                <li v-for="week in weeks" :key="week.start" class="flex h-full min-w-0 flex-1 flex-col justify-end" :title="date(week.start) + ' · ' + week.count">
                    <span class="sr-only">{{ date(week.start) }}</span>
                    <span class="mb-1 text-center text-xs tabular-nums text-muted">{{ week.count }}</span>
                    <span class="min-h-px rounded-t bg-brand-700 dark:bg-brand-300" :style="{ height: (week.count / peak * 76) + '%' }" />
                </li>
            </ol>
            <div v-if="weeks.length" class="mt-2 flex justify-between text-xs text-muted"><span>{{ date(weeks[0].start) }}</span><span>{{ date(weeks[weeks.length - 1].start) }}</span></div>
        </template>
    </section>
</template>
