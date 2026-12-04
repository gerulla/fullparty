<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ActivityMissingAssignment } from '@/Types/ActivityRoster'
import { createDateTimeFormatter } from '@/utils/dateTimeFormat'
import { localizedValue } from '@/utils/localizedValue'
import RosterSectionCard from './RosterSectionCard.vue'

const props = defineProps<{
    entries: ActivityMissingAssignment[]
    canRestore: boolean
    pendingIds: number[]
    fallbackLocale: string
}>()
const emit = defineEmits<{ restore: [assignmentId: number] }>()
const { t, locale } = useI18n()
const formatter = computed(() => createDateTimeFormatter(locale.value, { dateStyle: 'medium', timeStyle: 'short' }))

function slotLabel(entry: ActivityMissingAssignment) {
    return localizedValue(entry.group_label, locale.value, props.fallbackLocale)
        || localizedValue(entry.slot_label, locale.value, props.fallbackLocale)
        || t('groups.activities.management.messages.unknown_slot')
}
</script>

<template>
    <RosterSectionCard kind="missing" :count="entries.length">
        <p v-if="!entries.length" class="text-sm leading-5 text-muted">{{ t('groups.activities.management.messages.no_absent_players') }}</p>
        <ul v-else class="divide-y divide-default/70">
            <li v-for="entry in entries" :key="entry.id"
                class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-[auto_minmax(0,1fr)_minmax(0,1fr)_auto]">
                <UAvatar :src="entry.character?.avatar_url ?? undefined" icon="i-lucide-user-round" size="md" alt="" />
                <div class="min-w-0">
                    <p class="break-words text-sm font-semibold text-highlighted">{{ entry.character?.name || t('groups.activities.management.messages.unknown_character') }}</p>
                    <p class="text-sm text-muted">{{ entry.character?.world || t('groups.activities.management.messages.unknown_world') }}</p>
                </div>
                <div class="col-start-2 row-start-2 text-sm sm:col-start-3 sm:row-start-1">
                    <p class="text-default">{{ slotLabel(entry) }}</p>
                    <time v-if="entry.marked_missing_at" :datetime="entry.marked_missing_at" class="text-xs text-muted">
                        {{ formatter.format(new Date(entry.marked_missing_at)) }}
                    </time>
                </div>
                <UButton :label="t('groups.activities.management.messages.undo_missing')" icon="i-lucide-rotate-ccw"
                    variant="soft" color="neutral" size="sm" class="col-start-3 row-start-1 rounded-lg sm:col-start-4"
                    :loading="pendingIds.includes(entry.id)" :disabled="!canRestore" @click="emit('restore', entry.id)" />
            </li>
        </ul>
    </RosterSectionCard>
</template>
