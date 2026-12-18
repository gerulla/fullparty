<script setup lang="ts">
import { defineAsyncComponent } from 'vue'
import { useAccountPromptQueue } from '@/composables/useAccountPromptQueue'
import ReportFeedbackHost from '@/components/Shared/Reports/ReportFeedbackHost.vue'
import GroupIntegrationConsentPrompt from '@/components/Groups/Integrations/GroupIntegrationConsentPrompt.vue'

const { userId, atHome, setup, step, active, changelog, feedback, consent } = useAccountPromptQueue()
const { isOpen, loading, error, article, history, historyOpen, historyLoading, historyError, hasMore } = changelog
const { next, count, busy, failed } = feedback
const MedasUpdateTour = defineAsyncComponent(() => import('./MedasUpdateTour.vue'))
const WelcomeOnboardingModal = defineAsyncComponent(() => import('./WelcomeOnboardingModal.vue'))
const ChangelogModal = defineAsyncComponent(() => import('@/components/Changelog/ChangelogModal.vue'))
</script>

<template>
    <template v-if="setup && atHome" :key="userId">
        <MedasUpdateTour v-if="setup === 'medas'" />
        <WelcomeOnboardingModal v-else />
    </template>
    <template v-else-if="!setup && !step">
        <ChangelogModal v-if="active === 'changelog'" :open="isOpen" :loading="loading" :error="error" :article="article" :history="history"
            :history-open="historyOpen" :history-loading="historyLoading" :history-error="historyError" :has-more="hasMore"
            @close="changelog.close" @closed="active = null" @load="changelog.load" @retry-article="changelog.retryArticle" @older="changelog.older" />
        <ReportFeedbackHost v-else-if="active === 'feedback'" :next="next" :count="count" :busy="busy" :failed="failed"
            @acknowledge="feedback.acknowledge" @closed="active = null" />
        <GroupIntegrationConsentPrompt v-else-if="active === 'consent' && consent" :key="consent.id" :pending="consent" />
    </template>
</template>
