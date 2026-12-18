<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import V2Layout from '@/Layouts/V2Layout.vue'
import ProfileHeader from '@/components/Profile/ProfileHeader.vue'
import ProfileCompletionSeal from '@/components/Profile/ProfileCompletionSeal.vue'
import ProfileAchievements from '@/components/Profile/ProfileAchievements.vue'
import ProfileGroups from '@/components/Profile/ProfileGroups.vue'
import ProfileParticipation from '@/components/Profile/ProfileParticipation.vue'
import ProfileRunList from '@/components/Profile/ProfileRunList.vue'
import type { DashboardHomeBanner } from '@/Types/Dashboard'
import type { PlayerPlatform } from '@/Types/Settings'
import type { ParticipationWeeks, ProfileAchievementsData, ProfileGroup, ProfileRunPage } from '@/Types/Profile'

defineOptions({ layout: (h, page) => h(V2Layout, { fullBleed: true, showSystemBanner: true }, () => page) })
defineProps<{
    profileId: number
    name: string
    platforms: PlayerPlatform[]
    avatarUrl: string | null
    backgroundImage: string | null
    description: string | null
    character: DashboardHomeBanner['character'] | null
    setupComplete: boolean
    achievements?: ProfileAchievementsData
    featuredGroups?: ProfileGroup[]
    showRecentActivity: boolean
    weeklyParticipation?: ParticipationWeeks
    runHistory?: ProfileRunPage
}>()
</script>

<template>
    <Head :title="character?.name || name" />
    <ProfileHeader :name="name" :platforms="platforms" :avatar-url="avatarUrl" :character="character" :background-image="backgroundImage" :description="description">
        <template #badge><ProfileCompletionSeal v-if="setupComplete" /></template>
    </ProfileHeader>
    <div :key="profileId" class="mx-auto w-full max-w-6xl space-y-7 px-4 pb-12 sm:space-y-9 sm:px-6 lg:px-8">
        <ProfileAchievements v-if="achievements" :achievements="achievements" />
        <ProfileGroups v-if="featuredGroups" :featured="featuredGroups" />
        <template v-if="showRecentActivity">
            <ProfileParticipation :weeks="weeklyParticipation" />
            <ProfileRunList :user-id="profileId" :initial="runHistory" />
        </template>
    </div>
</template>
