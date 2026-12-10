<script setup lang="ts">
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import type { AttendeeActivity } from '@/Types/ActivityAttendee'
import RunOverviewRosterCard from './RunOverviewRosterCard.vue'

const props = defineProps<{ activity: AttendeeActivity; groupSlug: string }>()
const page = usePage()
const viewerSlots = computed(() => {
    const userId = page.props.auth?.user?.id
    return typeof userId === 'number' ? props.activity.slots.filter(slot => slot.assigned_character?.user_id === userId) : []
})
const focusedSlotId = computed(() => viewerSlots.value.find(slot => !slot.is_bench && !slot.is_fill_in)?.id ?? null)
</script>

<template>
    <RunOverviewRosterCard :activity="activity" :group-slug="groupSlug" :focused-slot-id="focusedSlotId" :show-self="viewerSlots.length > 0" />
</template>
