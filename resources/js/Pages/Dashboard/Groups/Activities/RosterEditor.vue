<script setup lang="ts">
import { computed, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useToast } from '@nuxt/ui/composables'
import V2Layout from '@/Layouts/V2Layout.vue'
import DevelopmentPreviewMenu from '@/components/Shared/DevelopmentPreviewMenu.vue'
import PostRunActionsPanel from '@/components/Groups/Activities/PostRunActionsPanel.vue'
import PostRunInvitationsModal from '@/components/Groups/Activities/PostRunInvitationsModal.vue'
import RecurringRunOptionsModal from '@/components/Groups/Activities/RecurringRunOptionsModal.vue'
import { previewAttendance, previewSeries } from '@/components/Groups/Activities/runOperationPreviewData'
import RosterEditorHeader from '@/components/Groups/Activities/RosterEditorHeader.vue'
import RosterEditorWorkspace from '@/components/Groups/Activities/RosterEditorWorkspace.vue'
import { rosterEditorTabs, type RosterEditorPage, type RosterEditorTab } from '../../../../Types/ActivityManagement'

defineOptions({ layout: V2Layout })
const props = defineProps<RosterEditorPage>()
const page = usePage()
const { t } = useI18n()
const toast = useToast()
const previewEnabled = computed(() => page.props.theme_preview_enabled === true)
const previewPostRun = ref(false)
const previewInvitationsOpen = ref(false)
const previewSeriesOpen = ref(false)
const section = computed<RosterEditorTab>({
    get() {
        if (props.activity.externally_managed) return 'operations'
        const tab = new URL(page.url, window.location.origin).searchParams.get('tab')
        if (tab === 'tools') return 'operations'
        return rosterEditorTabs.find(value => value === tab) ?? 'roster'
    },
    set(tab) {
        if (tab !== 'operations') previewPostRun.value = false
        const url = new URL(window.location.href)
        url.searchParams.set('tab', tab)
        router.push({ url: url.pathname + url.search + url.hash, preserveState: true, preserveScroll: true })
    },
})

function openPostRunPreview() {
    previewInvitationsOpen.value = false
    previewPostRun.value = true
    if (section.value !== 'operations') section.value = 'operations'
}
</script>

<template>
    <DevelopmentPreviewMenu v-if="previewEnabled" :active="previewPostRun || previewSeriesOpen" v-slot="{ close }">
        <UButton icon="i-lucide-flag" color="neutral" variant="soft" class="justify-start rounded-md"
            :label="t('run_operations.preview_post_run')" @click="close(); openPostRunPreview()" />
        <UButton icon="i-lucide-calendar-sync" color="neutral" variant="soft" class="justify-start rounded-md"
            :label="t('run_operations.preview_recurring')" @click="close(); previewSeriesOpen = true" />
    </DevelopmentPreviewMenu>
    <RecurringRunOptionsModal v-if="previewEnabled && previewSeriesOpen" v-model:open="previewSeriesOpen"
        :group-slug="group.slug" :activity-id="activity.id" :preview-data="previewSeries" />
    <RosterEditorWorkspace :key="activity.id" v-bind="props" :section="section" @review-roster="section = 'roster'">
        <template v-if="previewEnabled && previewPostRun" #operations-preview="{ run }">
            <div class="mt-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm text-muted">{{ t('run_operations.preview_sample') }}</p>
                    <UButton icon="i-lucide-x" color="neutral" variant="ghost" size="sm"
                        :label="t('run_operations.exit_preview')" @click="previewPostRun = false" />
                </div>
                <PostRunActionsPanel can-invite @invite="previewInvitationsOpen = true"
                    @export-roster="toast.add({ title: t('run_operations.preview_finished'), icon: 'i-lucide-check', color: 'success' })" />
                <PostRunInvitationsModal v-if="previewInvitationsOpen" v-model:open="previewInvitationsOpen"
                    :group-slug="group.slug" :activity-id="activity.id" :preview-data="previewAttendance(run)" />
            </div>
        </template>
        <template #header="{ run, stage, title, activityType, assigned, schedule, publish, complete, openOverview, openPartyFinder }">
            <RosterEditorHeader v-model="section" :run="run" :stage="stage" :title="title"
                :activity-type="activityType" :assigned="assigned" :group="group"
                @schedule="schedule" @publish="publish" @complete="complete"
                @overview="openOverview" @party-finder="openPartyFinder" />
        </template>
    </RosterEditorWorkspace>
</template>
