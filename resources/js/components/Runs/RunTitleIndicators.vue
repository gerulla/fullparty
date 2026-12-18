<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import sproutIcon from '@/assets/new-adventurer.png'

defineProps<{ beginnerFriendly: boolean; recurring: boolean }>()
const { t } = useI18n()
</script>

<template>
    <span v-if="beginnerFriendly || recurring" class="ms-1 inline-flex shrink-0 items-center gap-0.5 align-middle">
        <UTooltip v-if="beginnerFriendly" :text="t('groups.activities.create.summary.beginner_friendly')" disable-hoverable-content>
            <img :src="sproutIcon" :alt="t('groups.activities.create.summary.beginner_friendly')" class="size-5" draggable="false">
        </UTooltip>
        <UTooltip v-if="recurring" :text="t('groups.activities.repeats.title')" disable-hoverable-content>
            <span class="inline-flex size-5 items-center justify-center">
                <UIcon name="i-lucide-repeat-2" class="size-4" aria-hidden="true" />
                <span class="sr-only">{{ t('groups.activities.repeats.title') }}</span>
            </span>
        </UTooltip>
    </span>
</template>
