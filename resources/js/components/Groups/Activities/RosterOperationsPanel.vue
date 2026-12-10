<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { ActivityDetails } from '@/Types/ActivityManagement'
import type { ActivityStatus } from '@/Types/ActivityCore'
import { canCancelActivity, canDeleteActivity, isArchivedActivityStatus } from '@/utils/activityLifecycle'
import PostRunActionsPanel from './PostRunActionsPanel.vue'
import RosterOperationGroup from './RosterOperationGroup.vue'
import RosterOperationRow from './RosterOperationRow.vue'
import RosterRunStages from './RosterRunStages.vue'
import RunNonMembersModal from './RunNonMembersModal.vue'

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
const nonMembersOpen = ref(false)
</script>

<template>
    <section :aria-label="t(management + 'wall.run_actions')" class="space-y-4">
        <RosterRunStages :stage="stage" :run="run" :now="now" @schedule="emit('schedule')"
            @publish="emit('publish')" @complete="emit('complete')" />

        <PostRunActionsPanel v-if="run.status === 'complete' && !run.external_signup_url" :can-invite="run.can_invite_attendees"
            @invite="emit('invite')" @export-roster="emit('exportRoster')" />
        <div v-else-if="run.status !== 'complete'" class="@container">
            <div class="grid items-start gap-3 @2xl:grid-cols-2" :class="{ '@5xl:grid-cols-3': !run.external_signup_url }">
                <RosterOperationGroup :title="t(management + 'action_groups.run_settings')">
                    <RosterOperationRow v-if="!archived" icon="i-lucide-pencil" :label="t(management + 'edit')"
                        :description="t(copy + 'edit')" @click="emit('edit')" />
                    <RosterOperationRow icon="i-lucide-copy" :label="t(management + 'duplicate_run')"
                        :description="t(copy + 'duplicate')" @click="emit('duplicate')" />
                    <RosterOperationRow v-if="run.can_manage_series" icon="i-lucide-calendar-sync" @click="emit('recurring')" :label="t(management + 'recurring_options')"
                        :description="t(copy + 'recurring')" />
                    <RosterOperationRow v-if="canDeleteActivity(run.status)" destructive icon="i-lucide-trash-2"
                        :label="t(management + 'delete_activity')" :description="t(copy + 'delete')" @click="emit('delete')" />
                    <RosterOperationRow v-else-if="canCancelActivity(run.status)" destructive icon="i-lucide-ban" :label="t(management + 'cancel_activity')"
                        :description="t(copy + 'cancel')" @click="emit('cancel')" />
                </RosterOperationGroup>
                <RosterOperationGroup :title="t(management + 'action_groups.sharing')">
                    <RosterOperationRow icon="i-lucide-external-link" :label="t(management + 'view_overview')"
                        :description="t(copy + 'overview')" @click="emit('overview')" />
                    <RosterOperationRow v-if="run.external_signup_url && ['assigned', 'upcoming', 'ongoing'].includes(run.status)" icon="i-lucide-image" :label="t('external_runs.edit_roster')" :description="t('external_runs.roster_help')" @click="emit('publish')" />
                    <RosterOperationRow v-if="!run.external_signup_url && canOpenApplication" icon="i-lucide-link" trailing-icon="i-lucide-copy"
                        :label="t('groups.activities.application.confirmation.copy_link')" :description="t(copy + 'copy')" @click="emit('copyApplicationLink')" />
                    <RosterOperationRow v-if="!run.external_signup_url && canOpenApplication" icon="i-lucide-file-text" :label="t(management + 'overview.go_to_application')"
                        :description="t(copy + 'application')" @click="emit('openApplication')" />
                    <RosterOperationRow v-if="!archived && !run.external_signup_url" icon="i-lucide-megaphone" :label="t('party_finder.publish.button')"
                        :description="t(copy + 'pf')" @click="emit('partyFinder')" />
                </RosterOperationGroup>
                <RosterOperationGroup v-if="!run.external_signup_url" :title="t(management + 'action_groups.players_and_roster')"
                    class="@2xl:col-span-2 @5xl:col-span-1" :split-on-tablet="!archived">
                    <RosterOperationRow v-if="!archived" icon="i-lucide-users-round"
                        :label="t('run_operations.non_members.action')" :description="t('run_operations.non_members.description')"
                        @click="nonMembersOpen = true" />
                    <RosterOperationRow v-if="!archived" icon="i-lucide-crown" :label="t(management + 'mark_raid_leaders')"
                        :description="t(copy + 'leaders')" :disabled="!canMarkRaidLeaders" :loading="markingRaidLeaders" @click="emit('markRaidLeaders')" />
                    <RosterOperationRow icon="i-lucide-download" :label="t(management + 'overview.export_csv')"
                        :description="t(copy + 'export')" @click="emit('exportRoster')" />
                </RosterOperationGroup>
            </div>
        </div>
        <div v-if="!run.external_signup_url" class="flex justify-end">
            <UButton :to="route('groups.dashboard.activities.show', { group: groupSlug, activity: run.id, _query: { legacy: 1 } }, false)"
                icon="i-lucide-history" :label="t('run_operations.use_legacy_editor')" color="neutral" variant="ghost"
                class="min-h-10 rounded-lg" />
        </div>
        <RunNonMembersModal v-if="nonMembersOpen && !archived && !run.external_signup_url" :key="run.id"
            :group="groupSlug" :activity="run.id" @close="nonMembersOpen = false" />
    </section>
</template>
