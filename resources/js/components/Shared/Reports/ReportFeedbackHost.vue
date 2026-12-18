<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { ReportFeedback } from '@/Types/Reports'

const { t } = useI18n()
defineProps<{ next: ReportFeedback | null; count: number; busy: boolean; failed: boolean }>()
const emit = defineEmits<{ acknowledge: []; closed: [] }>()
</script>

<template>
    <UModal :open="Boolean(next)" :title="t(next?.audience === 'owner' ? 'reports.owner_notice_title' : 'reports.feedback_title')"
        :description="t(next?.audience === 'owner' ? 'reports.owner_notice_description' : 'reports.feedback_description')"
        :dismissible="false" :close="false" @after:leave="emit('closed')"
        :ui="{ content: 'rounded-2xl bg-elevation-1 shadow-xl dark:bg-elevation-3 dark:[--ui-primary:var(--color-brand-400)]', title: 'text-xl font-semibold', header: 'border-0 pb-0 sm:pb-0', footer: 'flex-wrap justify-end' }">
        <template #body>
            <div v-if="next" :key="next.id" aria-live="polite" class="space-y-4">
                <div class="flex items-start gap-3 rounded-xl bg-elevation-2 p-4 dark:bg-elevation-4">
                    <UIcon :name="next.audience === 'owner' ? 'i-lucide-shield' : 'i-lucide-flag'" class="mt-0.5 size-5 shrink-0 text-muted" />
                    <div class="min-w-0 space-y-1">
                        <p class="font-semibold break-words text-highlighted">{{ next.item_title }}</p>
                        <p class="whitespace-pre-wrap break-words text-sm/6">{{ t((next.audience === 'owner' ? 'reports.owner_notice.' : 'reports.feedback.') + next.template, { item: next.item_title, message: next.message ?? '' }) }}</p>
                    </div>
                </div>
                <UAlert v-if="failed" color="error" variant="soft" icon="i-lucide-circle-alert" class="rounded-lg" :description="t('reports.errors.acknowledge')" />
            </div>
        </template>
        <template #footer>
            <p v-if="count > 1" class="mr-auto text-sm text-muted">{{ t('reports.feedback_remaining', { count }) }}</p>
            <UButton icon="i-lucide-check" class="rounded-lg" :loading="busy" :label="t('reports.acknowledge')" @click="emit('acknowledge')" />
        </template>
    </UModal>
</template>
