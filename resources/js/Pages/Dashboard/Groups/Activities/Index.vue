<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import RunCalendar from '@/components/Runs/RunCalendar.vue'
import type { ActivityIndexItem, GroupQuickCreateShortcut } from '@/Types/ActivityCore'

defineProps<{
    group: { slug: string; permissions: { can_manage_activities: boolean } }
    activities: ActivityIndexItem[]
    quickCreateShortcuts: GroupQuickCreateShortcut[]
}>()
const { t } = useI18n()
</script>

<template>
    <RunCalendar :group="group" :activities="activities" :quick-create-shortcuts="quickCreateShortcuts">
        <template v-if="group.permissions.can_manage_activities" #search-actions>
            <UButton :to="route('groups.dashboard.activities.create', { group: group.slug })"
                icon="i-lucide-calendar-plus" color="primary" variant="solid"
                class="size-10 shrink-0 justify-center rounded-lg p-0 sm:h-8 sm:w-auto sm:px-3"
                :title="t('groups.dashboard.navigation.create_run')">
                <span class="sr-only sm:not-sr-only">{{ t('groups.dashboard.navigation.create_run') }}</span>
            </UButton>
        </template>
    </RunCalendar>
</template>
