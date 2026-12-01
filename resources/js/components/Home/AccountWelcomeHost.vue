<script setup lang="ts">
import { defineAsyncComponent } from 'vue'
import { usePage } from '@inertiajs/vue3'

const page = usePage()
const MedasUpdateTour = defineAsyncComponent(() => import('./MedasUpdateTour.vue'))
const WelcomeOnboardingModal = defineAsyncComponent(() => import('./WelcomeOnboardingModal.vue'))
</script>

<template>
    <template v-if="page.props.auth?.user?.email_verified_at" :key="page.props.auth.user.id">
        <MedasUpdateTour v-if="page.props.auth.user.medas_tour_pending" />
        <WelcomeOnboardingModal v-else-if="page.props.onboarding?.required" />
    </template>
</template>
