<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import V2Layout from '@/Layouts/V2Layout.vue'
import ProfileHeader from '@/components/Profile/ProfileHeader.vue'
import ProfileEditModal from '@/components/Profile/ProfileEditModal.vue'
import ProfilePreviewControls from '@/components/Profile/ProfilePreviewControls.vue'
import ProfileSetupCelebration from '@/components/Profile/ProfileSetupCelebration.vue'
import ProfileAchievements from '@/components/Profile/ProfileAchievements.vue'
import ProfileGroups from '@/components/Profile/ProfileGroups.vue'
import ProfileParticipation from '@/components/Profile/ProfileParticipation.vue'
import ProfileRunList from '@/components/Profile/ProfileRunList.vue'
import type { DashboardProfile, DashboardHomeProfileOptions, DashboardHomeBanner, DashboardAccountCompletion } from '@/Types/Dashboard'
import type { ParticipationWeeks, ProfileAchievementsData, ProfileGroup, ProfileRunPage } from '@/Types/Profile'

defineOptions({ layout: (h, page) => h(V2Layout, { fullBleed: true, showSystemBanner: true }, () => page) })
defineProps<{
    profile: DashboardProfile
    homeProfileOptions: DashboardHomeProfileOptions
    homeBanner: DashboardHomeBanner
    homeAccountCompletion?: DashboardAccountCompletion
    featuredGroups: ProfileGroup[]
    achievements?: ProfileAchievementsData
    weeklyParticipation?: ParticipationWeeks
    runHistory?: ProfileRunPage
}>()
const { t } = useI18n()
const editor = useTemplateRef('editor')
const header = useTemplateRef('header')
const celebration = useTemplateRef('celebration')
</script>

<template>
    <Head :title="t('navigation.topbar.menu.profile')" />
    <ProfilePreviewControls :can-replay="!!homeAccountCompletion" @replay="celebration?.replay()" />
    <ProfileHeader ref="header" :name="profile.name" :platforms="profile.platforms" :avatar-url="profile.avatar_url" :character="homeBanner.character"
        :background-image="profile.home_profile.background_image_url" :description="profile.home_profile.description">
        <template #empty-bio>
            <button type="button" class="mt-2 rounded text-sm text-brand-700 underline-offset-4 hover:underline dark:text-brand-300" @click="editor?.open('bio')">{{ t('profile.add_bio') }}</button>
        </template>
        <template #action>
            <UButton icon="i-lucide-pencil" color="brand" variant="outline" :label="t('profile.edit')"
                class="col-start-2 row-start-1 mt-3 justify-self-end rounded-lg px-3.5 text-brand-700 ring-brand-400/70 sm:col-start-3 sm:mt-5 dark:text-brand-300" @click="editor?.open()" />
        </template>
    </ProfileHeader>
    <ProfileEditModal ref="editor" :profile="profile" :home-profile-options="homeProfileOptions" />
    <div class="mx-auto w-full max-w-6xl space-y-7 px-4 pb-12 sm:space-y-9 sm:px-6 lg:px-8">
        <ProfileSetupCelebration ref="celebration" :avatar="header?.avatar ?? null" :user-id="profile.id" :earned="profile.setup_celebrated" :completion="homeAccountCompletion" />
        <ProfileAchievements v-if="achievements" :user-id="profile.id" :achievements="achievements" />
        <ProfileGroups :user-id="profile.id" :featured="featuredGroups" />
        <ProfileParticipation :weeks="weeklyParticipation" />
        <ProfileRunList :user-id="profile.id" :initial="runHistory" />
    </div>
</template>
