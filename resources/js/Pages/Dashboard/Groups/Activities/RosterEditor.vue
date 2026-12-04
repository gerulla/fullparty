<script setup lang="ts">
import { computed } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import V2Layout from '@/Layouts/V2Layout.vue'
import RosterEditorHeader from '@/components/Groups/Activities/RosterEditorHeader.vue'
import RosterEditorWorkspace from '@/components/Groups/Activities/RosterEditorWorkspace.vue'
import { rosterEditorTabs, type RosterEditorPage, type RosterEditorTab } from '../../../../Types/ActivityManagement'

defineOptions({ layout: V2Layout })
const props = defineProps<RosterEditorPage>()
const page = usePage()
const section = computed<RosterEditorTab>({
    get() {
        const tab = new URL(page.url, window.location.origin).searchParams.get('tab')
        return rosterEditorTabs.find(value => value === tab) ?? 'roster'
    },
    set(tab) {
        const url = new URL(window.location.href)
        url.searchParams.set('tab', tab)
        router.push({ url: url.pathname + url.search + url.hash, preserveState: true, preserveScroll: true })
    },
})
</script>

<template>
    <RosterEditorWorkspace :key="activity.id" v-bind="props" :section="section">
        <template #header="{ run, title, activityType, assigned, schedule, publish, complete, openOverview, openPartyFinder }">
            <RosterEditorHeader v-model="section" :run="run" :title="title"
                :activity-type="activityType" :assigned="assigned" :group="group"
                @schedule="schedule" @publish="publish" @complete="complete"
                @overview="openOverview" @party-finder="openPartyFinder" />
        </template>
    </RosterEditorWorkspace>
</template>
