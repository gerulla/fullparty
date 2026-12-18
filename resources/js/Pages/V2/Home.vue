<script setup lang="ts">
import {Head, Link, router, usePage} from '@inertiajs/vue3'
import { computed, defineAsyncComponent, ref } from 'vue'
import { useMedasTour } from '@/composables/useMedasTour'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import V2Layout from '@/Layouts/V2Layout.vue'
import type { V2HomeCharacter, V2HomeProps } from '../../Types/V2Home'
import CharacterSelector from "@/components/Home/CharacterSelector.vue";
import CharacterApplicationsBox from "@/components/Home/CharacterApplicationsBox.vue";
import UserGroupsBox from "@/components/Home/UserGroupsBox.vue";
import HomeRunSection from "@/components/Home/HomeRunSection.vue";
import FromYourGroups from "@/components/Home/FromYourGroups.vue";
import HomePreviewControls from '@/components/Home/HomePreviewControls.vue'
import HomeEmptyState from '@/components/Shared/IllustratedEmptyState.vue'

defineOptions({ layout: V2Layout })

const { t } = useI18n()
const HomeTour = defineAsyncComponent(() => import('@/components/Home/HomeTour.vue'))
const { step: tourStep } = useMedasTour()
const upcomingRunsIllustration = '/images/empty-states/upcoming-runs.webp'
const props = defineProps<V2HomeProps>()
const page = usePage()
const guestName = computed(() => page.props.guestAccount as string | null)
const canPreview = computed(() => page.props.theme_preview_enabled === true && !guestName.value)
const refreshing = ref(false)
const simulateEmptyAccount = ref(false)
const emptyAccount = computed(() => canPreview.value && simulateEmptyAccount.value)

// Inertia fetches each deferred prop after the initial page render.
const user = computed(() => props.user
    ? emptyAccount.value ? { ...props.user, characters: [] } : props.user
    : null)
const characters = computed(() => user.value?.characters ?? [])
const applications = computed(() => emptyAccount.value ? [] : props.applications ?? [])
const applicationHistory = computed(() => emptyAccount.value ? [] : props.applicationHistory ?? [])
const groups = computed(() => emptyAccount.value ? [] : props.groups ?? [])
const upcomingRuns = computed(() => emptyAccount.value ? [] : props.upcomingRuns ?? [])
const hostedRuns = computed(() => emptyAccount.value ? [] : props.hostedRuns ?? [])
const groupRuns = computed(() => emptyAccount.value ? [] : props.groupRuns ?? [])
const loading = computed(() => ({
    user: refreshing.value || (!emptyAccount.value && !guestName.value && props.user === undefined),
    applications: refreshing.value || (!emptyAccount.value && !guestName.value && props.applications === undefined),
    applicationHistory: refreshing.value || (!emptyAccount.value && !guestName.value && props.applicationHistory === undefined),
    groups: refreshing.value || (!emptyAccount.value && props.groups === undefined),
    upcomingRuns: refreshing.value || (!emptyAccount.value && props.upcomingRuns === undefined),
    hostedRuns: refreshing.value || (!emptyAccount.value && props.hostedRuns === undefined),
    groupRuns: refreshing.value || (!emptyAccount.value && props.groupRuns === undefined),
}))
// A deferred section can look empty on first render, especially when resuming a tour.
const tourReady = computed(() => !Object.values(loading.value).some(Boolean))

function refreshHomepage() {
    if (!canPreview.value || refreshing.value) return

    // Cancel any previous deferred requests before starting a fresh loading cycle.
    router.cancelAll({ async: true, sync: false, prefetch: false })
    simulateEmptyAccount.value = false
    refreshing.value = true
    // A full Inertia response clears deferred props, then reloads their groups independently.
    router.reload({
        fresh: true,
        onFinish: () => { refreshing.value = false },
    })
}

const selectedCharacterId = ref<number | null>(null)
const selected_character = computed({
	get: () => characters.value.find(character => character.id === selectedCharacterId.value)
		?? characters.value.find(character => character.is_primary)
		?? characters.value[0]
		?? null,
	set: (character: V2HomeCharacter | null) => {
		selectedCharacterId.value = character?.id ?? null
	},
})

</script>

<template>
    <Head :title="`${t('navigation.sidebar.dashboard')} `" />

    <HomePreviewControls v-if="canPreview" :refreshing="refreshing" :empty-account="emptyAccount"
        @refresh="refreshHomepage" @toggle-empty="simulateEmptyAccount = !simulateEmptyAccount" />

    <div class="home-theme flex w-full flex-col gap-8 xl:flex-row xl:gap-0">
		<div class="w-full min-w-0 flex-col items-stretch gap-6 self-start xl:w-[30%] xl:pr-8"
            :class="[guestName ? 'contents xl:flex' : 'flex', { 'xl:sticky xl:top-[calc(var(--ui-header-height)+2rem)]': !tourStep }]">
            <div class="home-panel" data-home-tour="character">
                <Link v-if="guestName" :href="route('account.characters')" class="flex items-center justify-between gap-3 rounded-lg bg-elevation-1 p-4 shadow-md focus-visible:outline-2 focus-visible:outline-primary dark:bg-elevation-3">
                    <UUser :name="guestName" :description="t('general.guest_account.widget')" :avatar="{ icon: 'i-lucide-user-round' }" />
                    <UIcon name="i-lucide-chevron-right" class="size-5 shrink-0 text-muted" />
                </Link>
                <CharacterSelector v-else v-model="selected_character" :user="user" :loading="loading.user" />
            </div>
			<CharacterApplicationsBox class="home-panel" data-home-tour="applications"
                :tour-tab="tourStep === 'upcoming' || tourStep === 'history' ? tourStep : undefined"
                :applications="applications" :history="applicationHistory" :loading="loading.user || loading.applications" :history-loading="loading.user || loading.applicationHistory" :character="selected_character"
                :guest-upcoming="guestUpcoming" :guest-history="guestHistory" />
			<div class="home-panel" data-home-tour="groups" :class="guestName ? 'order-last xl:order-none' : 'hidden xl:block'">
				<UserGroupsBox :groups="groups" :loading="loading.groups" :guest="Boolean(guestName)" />
			</div>
		</div>
		<div class="flex w-full min-w-0 flex-col items-stretch gap-8 xl:w-[70%]">
			<HomeRunSection data-home-tour="runs" :runs="upcomingRuns" :loading="loading.upcomingRuns" find-more
                :title="t('dashboard.upcoming_runs.title')" :loading-label="t('dashboard.upcoming_runs.loading')">
                <template #empty>
                    <HomeEmptyState spacious
                        :title="t('dashboard.empty_states.upcoming.title')"
                        :description="t('dashboard.empty_states.upcoming.description')"
                        :action-label="t('dashboard.empty_states.find_runs')"
                        :action-to="route('dashboard.runs.index')">
                        <template #illustration>
                            <img :src="upcomingRunsIllustration" alt="" aria-hidden="true"
                                class="h-40 w-48 object-contain" width="192" height="160" loading="lazy" decoding="async">
                        </template>
                    </HomeEmptyState>
                </template>
            </HomeRunSection>
            <HomeRunSection v-if="hostedRuns.length" data-home-tour="hosting" :runs="hostedRuns"
                :title="t('dashboard.hosted_runs.title')" />
			<FromYourGroups v-if="!guestName" data-home-tour="groupRuns" :groups="groupRuns" :loading="loading.groupRuns" />
		</div>
	</div>
    <HomeTour v-if="tourStep && tourReady" :step="tourStep" :has-hosted-runs="hostedRuns.length > 0"
        :empty="{
            character: !characters.length,
            upcoming: !applications.some(item => item.selected_character_id === selected_character?.id),
            history: !applicationHistory.some(item => item.selected_character_id === selected_character?.id),
            groups: !groups.length,
            runs: !upcomingRuns.length,
            groupRuns: !groupRuns.length,
        }" />
</template>

<style scoped>
@reference '../../../css/app.css';

.home-theme {
    --ui-primary: var(--color-brand-700);
    --ui-brand: var(--color-brand-700);
}

/* All homepage brand controls, including their hover/focus states, share this contrast. */
.dark .home-theme {
    --ui-primary: var(--color-brand-400);
    --ui-brand: var(--color-brand-400);
}
</style>
