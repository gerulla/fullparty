<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type { DashboardHomeBanner } from '@/Types/Dashboard'
import type { PlayerPlatform } from '@/Types/Settings'
import PlayerPlatformIcons from '@/components/Shared/PlayerPlatformIcons.vue'

const props = defineProps<{
    name: string
    platforms: PlayerPlatform[]
    avatarUrl: string | null
    backgroundImage: string | null
    description: string | null
    character: DashboardHomeBanner['character'] | null
}>()
const { t } = useI18n()
const avatar = useTemplateRef('avatar')
const unavailableAvatar = ref<string>()
const displayName = computed(() => props.character?.name || props.name)
const portrait = computed(() => {
    if (props.avatarUrl && props.avatarUrl !== unavailableAvatar.value) return props.avatarUrl
    return props.character?.avatar_url !== unavailableAvatar.value ? props.character?.avatar_url || undefined : undefined
})
defineExpose({ avatar })
</script>

<template>
    <header>
        <div class="profile-cover relative aspect-[4/1] min-h-96 max-h-[32rem] w-full bg-elevation-4">
            <img :src="backgroundImage || '/default-homepage-bg.jpg'" alt=""
                class="absolute inset-0 size-full object-cover" />
        </div>
        <div class="mx-auto w-full max-w-6xl px-4 sm:px-11 lg:px-13">
            <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 gap-y-2 pb-7 sm:grid-cols-[auto_minmax(0,1fr)_auto] sm:gap-x-6 sm:pb-9">
                <div ref="avatar" class="relative -mt-10 size-24 rounded-full shadow-lg ring-4 ring-elevation-2 dark:ring-elevation-1 sm:-mt-14 sm:size-40 lg:-mt-16 lg:size-44">
                    <UAvatar :src="portrait" :alt="displayName" @error="unavailableAvatar = avatarUrl ?? undefined" class="size-full rounded-full" />
                    <slot name="badge" />
                </div>
                <div class="col-span-full row-start-2 min-w-0 sm:col-span-1 sm:col-start-2 sm:row-start-1 sm:pt-4">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h1 class="text-2xl leading-tight font-bold tracking-tight wrap-anywhere text-highlighted sm:text-3xl">{{ displayName }}</h1>
                        <PlayerPlatformIcons :platforms="platforms" class="sm:text-lg" />
                    </div>
                    <p v-if="character?.world || character?.datacenter" class="mt-1 text-sm text-muted">
                        {{ [character?.world, character?.datacenter].filter(Boolean).join(' · ') }}
                    </p>
                    <p v-if="character?.display_job" class="mt-2 flex flex-wrap items-center gap-x-2 text-sm text-default">
                        <img v-if="character?.display_job.icon_url" :src="character?.display_job.icon_url" alt="" class="size-6 rounded" />
                        <span>{{ character?.display_job.name }}</span>
                        <template v-if="character?.display_job_level"><span aria-hidden="true" class="text-dimmed">·</span>
                            <span>{{ t('dashboard.character_panel.level', { level: character?.display_job_level }) }}</span>
                        </template>
                    </p>
                    <p v-if="description" class="mt-2 max-w-prose text-sm leading-relaxed whitespace-pre-line wrap-anywhere text-default">{{ description }}</p>
                    <slot v-else name="empty-bio" />
                </div>
                <slot name="action" />
            </div>
        </div>
    </header>
</template>
