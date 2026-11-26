<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import GroupHomeDashboard from '@/components/Groups/Dashboard/GroupHomeDashboard.vue'
import { invitationSampleSchedule } from '@/utils/invitationSampleSchedule'
import type { GroupHomeProfile } from '@/Types/Groups'

const props = defineProps<{ group: GroupHomeProfile }>()
const { t, locale } = useI18n()
const now = new Date()
const home = computed(() => ({
    ...props.group,
    ...invitationSampleSchedule(now, locale.value, t),
    applied_activities: [],
    hosted_activities: [],
    hosted_run_notifications: [],
}))
</script>

<template>
    <div inert aria-hidden="true">
        <GroupHomeDashboard :group="home" />
    </div>
</template>
