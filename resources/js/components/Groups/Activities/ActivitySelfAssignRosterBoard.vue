<script setup lang="ts">
import type { AttendeeActivity } from '@/Types/ActivityAttendee'
import type { ActivitySlot } from '@/Types/ActivityRoster'
import RunOverviewRosterCard from './RunOverviewRosterCard.vue'
import ActivitySelfAssignRosterSlot from './ActivitySelfAssignRosterSlot.vue'

defineProps<{
    activity: AttendeeActivity
    groupSlug: string
    canSelfAssign: boolean
    previewOnly: boolean
    hasCharacters: boolean
    viewerAssignedSlotId: number | null
    pendingSlotId: number | null
}>()
const emit = defineEmits<{ assign: [slot: ActivitySlot]; remove: [slot: ActivitySlot] }>()
</script>

<template>
    <RunOverviewRosterCard :activity="activity" :group-slug="groupSlug" :focused-slot-id="viewerAssignedSlotId"
        :show-self="viewerAssignedSlotId !== null" spacious>
        <template #default="{ slot, progressStatus, roleHighlights, compositionTone }">
            <ActivitySelfAssignRosterSlot :slot="slot" :progress-status="progressStatus" :role-highlights="roleHighlights"
                :composition-tone="compositionTone" :can-self-assign="canSelfAssign" :preview-only="previewOnly"
                :has-characters="hasCharacters" :viewer-assigned-slot-id="viewerAssignedSlotId" :is-pending="pendingSlotId === slot.id"
                @assign="emit('assign', $event)" @remove="emit('remove', $event)" />
        </template>
    </RunOverviewRosterCard>
</template>
