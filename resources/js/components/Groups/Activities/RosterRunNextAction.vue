<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { canCompleteActivity, canPublishActivityRoster, canScheduleActivity } from '@/utils/activityLifecycle'

defineProps<{ status: string }>()
const emit = defineEmits<{ schedule: []; publish: []; complete: []; overview: [] }>()
const { t } = useI18n()
</script>

<template>
    <UButton v-if="canScheduleActivity(status)" class="rounded-lg" icon="i-lucide-calendar-check-2"
        :label="t('groups.activities.management.schedule_activity')" @click="emit('schedule')" />
    <UButton v-else-if="canPublishActivityRoster(status)" class="rounded-lg" icon="i-lucide-send"
        :label="t('groups.activities.management.publish_roster')" @click="emit('publish')" />
    <UButton v-else-if="canCompleteActivity(status)" class="rounded-lg" icon="i-lucide-flag"
        :label="t('groups.activities.management.complete_activity')" @click="emit('complete')" />
    <UButton v-else class="rounded-lg" icon="i-lucide-eye"
        :label="t('groups.activities.management.view_overview')" @click="emit('overview')" />
</template>
