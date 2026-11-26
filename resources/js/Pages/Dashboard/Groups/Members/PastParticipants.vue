<script setup lang="ts">
import { computed } from 'vue'
import type { GroupPastParticipantRecord } from '@/Types/Groups'
import GroupMembersTable from '@/components/Groups/GroupMembersTable.vue'
import MembersNotesModal from '@/components/Shared/Notes/MembersNotesModal.vue'
import { useMemberNotes } from '@/composables/useMemberNotes'

const props = defineProps<{ groupSlug: string; participants: GroupPastParticipantRecord[] }>()
const notes = useMemberNotes({ groupSlug: computed(() => props.groupSlug) })
</script>

<template>
    <div class="w-full">
        <MembersNotesModal :notes="notes" />
        <GroupMembersTable :group-slug="groupSlug" :members="participants" :notes="notes" past-participants can-view-activity-summary />
    </div>
</template>
