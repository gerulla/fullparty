<script setup lang="ts">
import { computed } from 'vue'
import type { ActivitySlot } from '@/Types/ActivityRoster'

const props = defineProps<{
    slot: ActivitySlot
    isViewer: boolean
    avatarClass?: string
}>()

const nameClass = computed(() => {
    if (props.isViewer) return 'text-primary'
    if (props.slot.is_raid_leader) return 'text-amber-900 dark:text-amber-300'
    if (props.slot.is_host) return 'text-sky-900 dark:text-sky-300'
    if (props.slot.attendance_status === 'late') return 'text-orange-900 dark:text-orange-300'
    return ''
})
</script>

<template>
    <UUser v-if="slot.assigned_character" size="sm" class="min-w-0"
        :name="slot.assigned_character.name"
        :description="slot.assigned_character.world + ' - ' + slot.assigned_character.datacenter"
        :avatar="{ src: slot.assigned_character.avatar_url ?? null }"
        :ui="{ avatar: avatarClass, wrapper: 'min-w-0', name: nameClass }">
        <template #name>
            <span class="flex min-w-0 items-center gap-1.5">
                <span data-slot-detail class="min-w-0 truncate group-data-[text-expanded]/roster-slot:whitespace-normal group-data-[text-expanded]/roster-slot:wrap-anywhere">
                    {{ slot.assigned_character.name }}
                </span>
                <UIcon v-if="slot.attendance_status === 'late'" name="i-mdi-clock-outline" class="size-3.5 shrink-0 text-current opacity-80" />
                <UIcon v-if="slot.attendance_status === 'checked_in' || slot.checked_in_at !== null" name="i-mdi-check-bold" class="size-3.5 shrink-0 text-current opacity-80" />
            </span>
        </template>
    </UUser>
</template>
