<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useDateTimeFormat } from '@/composables/useDateTimeFormat'
import type { PersonalReport } from '@/Types/Reports'

defineProps<{ report: PersonalReport }>()
const { t } = useI18n()
const { formatDateTime } = useDateTimeFormat()
const stages = {
    new: { icon: 'i-lucide-inbox', color: 'neutral' },
    in_review: { icon: 'i-lucide-search', color: 'info' },
    awaiting_feedback: { icon: 'i-lucide-message-square-more', color: 'warning' },
    resolved: { icon: 'i-lucide-circle-check', color: 'success' },
} as const
const date = (value: string) => formatDateTime(value, { dateStyle: 'medium' })
</script>

<template>
    <article class="rounded-xl bg-elevation-1 p-4 shadow-sm ring-1 ring-default sm:p-5 dark:bg-elevation-3">
        <div class="flex flex-wrap items-start justify-between gap-x-5 gap-y-3">
            <div class="min-w-0 flex-1 basis-52">
                <p class="text-xs font-medium text-muted">{{ t('reports.types.' + report.type) }}</p>
                <h2 class="mt-1 break-words text-base font-semibold text-highlighted">{{ report.title }}</h2>
                <p class="mt-1 text-sm text-muted">{{ t('reports.reasons.' + report.reason) }}</p>
            </div>
            <UBadge :icon="stages[report.status].icon" :color="stages[report.status].color" variant="soft" class="rounded-full"
                :label="t('reports.mine.stage.' + report.status)" />
        </div>
        <p class="mt-3 text-xs text-muted"><time :datetime="report.submitted_at">{{ t('reports.mine.submitted', { date: date(report.submitted_at) }) }}</time></p>
        <details v-if="report.details" class="mt-3 text-sm">
            <summary class="w-fit cursor-pointer rounded-sm font-medium text-primary">{{ t('reports.mine.details') }}</summary>
            <p class="mt-2 whitespace-pre-wrap break-words leading-relaxed">{{ report.details }}</p>
        </details>
        <div v-if="report.decision" class="mt-4 space-y-1 border-t border-muted pt-3 text-sm">
            <h3 class="font-semibold">{{ t('reports.mine.decision', { date: date(report.decision.sent_at) }) }}</h3>
            <p class="whitespace-pre-wrap break-words leading-relaxed">{{ t('reports.feedback.' + report.decision.template, { item: report.decision.item_title, message: report.decision.message ?? '' }) }}</p>
        </div>
    </article>
</template>
