<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RunConfirmationContext } from '@/Types/ActivityManagement'
import { canAcceptActivityApplications } from '@/utils/activityLifecycle'
import RunConfirmationDetails from './RunConfirmationDetails.vue'

const props = defineProps<{ action: 'schedule' | 'publish'; run: RunConfirmationContext; pending: boolean }>()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ confirm: [] }>()
const { t } = useI18n()
const management = 'groups.activities.management.'
const stages = management + 'stages.'
const copy = management + 'confirmation.'
const scheduling = computed(() => props.action === 'schedule')
const modal = computed(() => management + (scheduling.value ? 'schedule_activity_modal.' : 'publish_roster_modal.'))
const items = computed(() => {
    if (!open.value) return []
    const run = props.run
    const visibility = run.is_public ? 'public' : 'members'
    const audience = run.is_public ? (run.allow_guest_applications ? 'guests' : 'accounts') : 'members'
    const who = t(stages + 'audience.' + audience)
    let joining = 'slot'
    if (run.needs_application) {
        joining = canAcceptActivityApplications('scheduled', run.starts_at)
            ? (run.starts_at ? 'apply_until_start' : 'apply')
            : 'closed_at_start'
    }
    if (scheduling.value) return [
        { icon: 'i-lucide-eye', title: t(stages + 'labels.visibility'), description: t(stages + 'visibility.' + visibility) },
        { icon: 'i-lucide-user-round-plus', title: t(stages + 'labels.joining'), description: run.external_signup_url ? t('external_runs.method_help') : t(stages + 'joining.' + joining, { who }) },
        { icon: 'i-lucide-bell', title: t(stages + 'labels.notifications'), description: t(stages + 'scheduled.notice') },
    ]
    const hasPlacements = run.slots.some(slot => slot.assigned_character_id != null)
    return [
        { icon: 'i-lucide-bell', title: t(copy + 'placement_notices'), description: t(hasPlacements ? stages + 'assigned.notice' : copy + 'empty_roster') },
        { icon: 'i-lucide-user-round-plus', title: t(stages + 'labels.joining'), description: t(stages + 'joining.' + joining, { who }) },
        { icon: 'i-lucide-list-restart', title: t(copy + 'after_publish'), description: t(stages + 'assigned.host') },
    ]
})
</script>

<template>
    <UModal v-model:open="open" :title="t(modal + 'title')" :dismissible="!pending" :close="!pending"
        :ui="{ content: 'sm:max-w-lg rounded-2xl bg-elevation-1 dark:bg-elevation-2 dark:[--ui-primary:var(--color-brand-400)]', title: 'text-lg font-semibold', footer: 'justify-end' }">
        <template #body>
            <RunConfirmationDetails :items="items" />
            <UAlert v-if="scheduling" color="info" variant="subtle" icon="i-lucide-lock-keyhole"
                class="mt-4 rounded-lg" :description="t(copy + 'access_locks')" />
            <UAlert v-else-if="run.needs_application && run.pending_application_count > 0" color="info" variant="subtle"
                icon="i-lucide-inbox" class="mt-4 rounded-lg" :description="t(copy + 'pending_queue')" />
        </template>
        <template #footer>
            <UButton color="neutral" variant="ghost" class="rounded-lg" :label="t('general.cancel')" :disabled="pending" @click="open = false" />
            <UButton color="primary" class="rounded-lg" :icon="scheduling ? 'i-lucide-calendar-check-2' : 'i-lucide-send'"
                :label="t(modal + 'confirm')" :loading="pending" @click="emit('confirm')" />
        </template>
    </UModal>
</template>
