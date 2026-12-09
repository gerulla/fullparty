<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { ActivityDetails } from '@/Types/ActivityManagement'
import type { ActivityStatus } from '@/Types/ActivityCore'
import { canCancelActivity, canDeleteActivity, isArchivedActivityStatus } from '@/utils/activityLifecycle'
import PostRunActionsPanel from './PostRunActionsPanel.vue'
import RosterOperationRow from './RosterOperationRow.vue'
import RosterRunStages from './RosterRunStages.vue'

const props = defineProps<{
    groupSlug: string
    run: ActivityDetails
    stage: ActivityStatus
    now: number
    canOpenApplication: boolean
    canMarkRaidLeaders: boolean
    markingRaidLeaders: boolean
}>()
const emit = defineEmits<{
    schedule: []; publish: []; complete: []; overview: []; edit: []; duplicate: []
    openApplication: []; copyApplicationLink: []; partyFinder: []; markRaidLeaders: []
    recurring: []; exportRoster: []; cancel: []; delete: []; invite: []
}>()
const { t } = useI18n()
const management = 'groups.activities.management.'
const copy = management + 'operations.'
const archived = computed(() => isArchivedActivityStatus(props.run.status))
</script>

<template>
    <section :aria-label="t(management + 'wall.run_actions')" class="space-y-4">
        <RosterRunStages :stage="stage" :run="run" :now="now" @schedule="emit('schedule')"
            @publish="emit('publish')" @complete="emit('complete')" />

        <PostRunActionsPanel v-if="run.status === 'complete'" :can-invite="run.can_invite_attendees"
            @invite="emit('invite')" @export-roster="emit('exportRoster')" />
        <div v-else class="grid gap-3 md:grid-cols-2">
            <section class="flex min-w-0 flex-col rounded-xl bg-elevation-1 p-3 ring ring-inset ring-default dark:bg-elevation-2 sm:p-4">
                <h2 class="px-2 pb-3 text-lg font-semibold tracking-tight text-highlighted">{{ t(management + 'action_groups.run_settings') }}</h2>
                <div class="divide-y divide-default border-t border-default">
                    <RosterOperationRow v-if="!archived" icon="i-lucide-pencil" :label="t(management + 'edit')"
                        :description="t(copy + 'edit')" @click="emit('edit')" />
                    <RosterOperationRow icon="i-lucide-copy" :label="t(management + 'duplicate_run')"
                        :description="t(copy + 'duplicate')" @click="emit('duplicate')" />
                    <RosterOperationRow v-if="run.can_manage_series" icon="i-lucide-calendar-sync" @click="emit('recurring')" :label="t(management + 'recurring_options')"
                        :description="t(copy + 'recurring')" />
                </div>
                <div v-if="canDeleteActivity(run.status) || canCancelActivity(run.status)" class="mt-auto pt-3">
                    <div class="border-t border-default">
                        <RosterOperationRow v-if="canDeleteActivity(run.status)" destructive icon="i-lucide-trash-2"
                            :label="t(management + 'delete_activity')" :description="t(copy + 'delete')" @click="emit('delete')" />
                        <RosterOperationRow v-else destructive icon="i-lucide-ban" :label="t(management + 'cancel_activity')"
                            :description="t(copy + 'cancel')" @click="emit('cancel')" />
                    </div>
                </div>
            </section>
            <section class="min-w-0 rounded-xl bg-elevation-1 p-3 ring ring-inset ring-default dark:bg-elevation-2 sm:p-4">
                <h2 class="px-2 pb-3 text-lg font-semibold tracking-tight text-highlighted">{{ t(management + 'action_groups.players_and_roster') }}</h2>
                <div class="divide-y divide-default border-t border-default">
                    <RosterOperationRow icon="i-lucide-external-link" :label="t(management + 'view_overview')"
                        :description="t(copy + 'overview')" @click="emit('overview')" />
                    <RosterOperationRow v-if="canOpenApplication" icon="i-lucide-link" trailing-icon="i-lucide-copy"
                        :label="t('groups.activities.application.confirmation.copy_link')" :description="t(copy + 'copy')" @click="emit('copyApplicationLink')" />
                    <RosterOperationRow v-if="canOpenApplication" icon="i-lucide-file-text" :label="t(management + 'overview.go_to_application')"
                        :description="t(copy + 'application')" @click="emit('openApplication')" />
                    <RosterOperationRow v-if="!archived" icon="i-lucide-megaphone" :label="t('party_finder.publish.button')"
                        :description="t(copy + 'pf')" @click="emit('partyFinder')" />
                    <RosterOperationRow v-if="!archived" icon="i-lucide-crown" :label="t(management + 'mark_raid_leaders')"
                        :description="t(copy + 'leaders')" :disabled="!canMarkRaidLeaders" :loading="markingRaidLeaders" @click="emit('markRaidLeaders')" />
                    <RosterOperationRow icon="i-lucide-download" :label="t(management + 'overview.export_csv')"
                        :description="t(copy + 'export')" @click="emit('exportRoster')" />
                </div>
            </section>
        </div>
        <div class="flex justify-end">
            <UButton :to="route('groups.dashboard.activities.show', { group: groupSlug, activity: run.id, _query: { legacy: 1 } }, false)"
                icon="i-lucide-history" :label="t('run_operations.use_legacy_editor')" color="neutral" variant="ghost"
                class="min-h-10 rounded-lg" />
        </div>
    </section>
</template>
