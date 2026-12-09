<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@nuxt/ui/composables'
import type { CompletionAttendanceSlot, RunConfirmationContext } from '@/Types/ActivityManagement'
import CompleteActivityModal from './CompleteActivityModal.vue'
import RunStageConfirmationModal from './RunStageConfirmationModal.vue'

const emit = defineEmits<{ close: [] }>()
const { t, locale } = useI18n()
const toast = useToast()
const management = 'groups.activities.management.'
const copy = management + 'confirmation_preview.'
const choices = [
    { key: 'schedule', label: 'schedule_activity', icon: 'i-lucide-calendar-check-2' },
    { key: 'publish', label: 'publish_roster', icon: 'i-lucide-send' },
    { key: 'complete', label: 'complete_activity', icon: 'i-lucide-flag' },
    { key: 'archive', label: 'complete_activity', icon: 'i-lucide-archive' },
] as const
const stage = ref<'menu' | typeof choices[number]['key']>('menu')
const exampleSlots: CompletionAttendanceSlot[] = [
    { id: 1, assigned_character_id: 1, is_bench: false, attendance_status: 'assigned', state_token: 'sample-1' },
    { id: 2, assigned_character_id: 2, is_bench: false, attendance_status: 'assigned', state_token: 'sample-2' },
    { id: 3, assigned_character_id: 3, is_bench: false, attendance_status: 'late', state_token: 'sample-3' },
]
const run: RunConfirmationContext = {
    starts_at: new Date(Date.now() + 86400000).toISOString(),
    is_public: true,
    allow_guest_applications: true,
    needs_application: true,
    pending_application_count: 2,
    slots: exampleSlots,
}
const milestones = computed(() => stage.value === 'complete' ? [1, 2, 3].map(n => ({
    id: n, milestone_key: 'encounter_' + n, milestone_label: { [locale.value]: t(copy + 'numbered_encounter', { n }) },
    kills: 0, best_progress_percent: null,
})) : [])
const points = computed(() => {
    const encounters = milestones.value.map(m => ({ key: m.milestone_key, label: m.milestone_label }))
    if (encounters.length) encounters.splice(1, 0, { key: 'checkpoint', label: { [locale.value]: t(management + 'complete_activity_modal.timeline.checkpoint') } })
    return encounters
})
const sample = computed(() => ({
    report_title: t(copy + 'report'), report_code: null, suggested_furthest_progress_key: 'encounter_2',
    milestones: [
        { milestone_key: 'encounter_1', kills: 2, best_progress_percent: 100 },
        { milestone_key: 'encounter_2', kills: 0, best_progress_percent: 64.5 },
    ],
}))

function finishPreview() {
    stage.value = 'menu'
    toast.add({ title: t(copy + 'finished'), color: 'success', icon: 'i-lucide-check' })
}
</script>

<template>
    <UModal v-if="stage === 'menu'" open :title="t(copy + 'title')"
        :ui="{ content: 'sm:max-w-lg rounded-2xl bg-elevation-1 dark:bg-elevation-2', title: 'text-lg font-semibold' }"
        @update:open="value => { if (!value) emit('close') }">
        <template #body>
            <p class="mb-4 text-sm leading-relaxed text-toned">{{ t(copy + 'help') }}</p>
            <div class="space-y-1">
                <UButton v-for="choice in choices" :key="choice.key" color="neutral" variant="ghost"
                    class="w-full gap-3 rounded-xl px-3 py-3 text-start" @click="stage = choice.key">
                    <UIcon :name="choice.icon" class="size-5 shrink-0 text-muted" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-highlighted">{{ t(management + choice.label) }}</span>
                        <span class="block text-sm font-normal text-toned">{{ t(copy + choice.key) }}</span>
                    </span>
                    <UIcon name="i-lucide-chevron-right" class="size-4 shrink-0 text-muted" />
                </UButton>
            </div>
        </template>
    </UModal>
    <RunStageConfirmationModal v-else-if="stage === 'schedule' || stage === 'publish'" :key="stage" open
        :action="stage" :run="run" :pending="false"
        @update:open="value => { if (!value) stage = 'menu' }"
        @confirm="stage = stage === 'schedule' ? 'publish' : 'complete'" />
    <CompleteActivityModal v-else open :report-source="{ sample }" :slots="exampleSlots" :is-submitting="false"
        :can-use-fflogs-completion="stage === 'complete'" :prog-points="points" :progress-milestones="milestones"
        @update:open="value => { if (!value) stage = 'menu' }" @confirm="finishPreview" />
</template>
