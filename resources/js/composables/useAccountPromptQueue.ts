import { computed, ref, watch, watchEffect } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import type { IntegrationPrompt } from '@/Types/GroupIntegration'
import { useChangelog } from './useChangelog'
import { useMedasTour } from './useMedasTour'
import { useReportFeedback } from './useReportFeedback'

export function useAccountPromptQueue() {
    const page = usePage<{
        auth?: { user?: { id: number; email_verified_at?: string; medas_tour_pending?: boolean } | null }
        onboarding?: { required: boolean } | null
        integrationConsent?: IntegrationPrompt | null
    }>()
    const user = computed(() => page.props.auth?.user)
    const userId = computed(() => user.value?.id)
    const verified = computed(() => !!user.value?.email_verified_at && !page.component.startsWith('auth/'))
    const setup = computed(() => {
        if (!verified.value) return null
        if (user.value?.medas_tour_pending) return 'medas'
        return page.props.onboarding?.required ? 'welcome' : null
    })
    const atHome = computed(() => page.component === 'V2/Home')
    const consent = computed(() => page.props.integrationConsent)
    const { step, resumeTour } = useMedasTour()
    const changelog = useChangelog()
    const feedback = useReportFeedback()
    const active = ref<'changelog' | 'feedback' | 'consent' | null>(null)
    let presentedEntry: number | null = null

    watch(userId, () => {
        active.value = null
        presentedEntry = null
    })

    // History restores can bypass the server's page redirect.
    watch([userId, atHome, setup], ([id, home, required]) => {
        if (required && !home) router.visit(route('dashboard'), { replace: true })
        if (id && home && !required) resumeTour()
    }, { immediate: true })

    watch(() => consent.value?.id, () => {
        if (active.value === 'consent') active.value = null
    })

    // Keep ownership through the closing animation, even if an acknowledgement
    // or a background refresh changes which prompts are pending.
    watchEffect(() => {
        if (setup.value || step.value || active.value) return
        const unread = verified.value && changelog.unread.value && presentedEntry !== changelog.latestId.value
        if (changelog.isOpen.value || unread) {
            active.value = 'changelog'
            presentedEntry = changelog.latestId.value
            if (!changelog.isOpen.value) changelog.open()
        } else if (feedback.next.value) {
            active.value = 'feedback'
        } else if (feedback.checked.value && consent.value && !page.component.startsWith('Legal/')) {
            active.value = 'consent'
        }
    })

    return { userId, atHome, setup, step, active, changelog, feedback, consent }
}
