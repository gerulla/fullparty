import { computed, ref, shallowRef } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { route } from 'ziggy-js'
import { homeTourSteps, medasSetupSteps, type HomeTourStep, type MedasSetupStep } from '@/Types/V2Home'

// The introduction, Home and the persistent search bar live in separate component trees.
const session = shallowRef<{ userId: number; preview: boolean; step: HomeTourStep } | null>(null)

export function useMedasTour() {
    const page = usePage<{ auth?: { user?: { id: number; platforms?: string[] } | null } }>()
    const userId = computed(() => page.props.auth?.user?.id)
    const step = computed(() => {
        const current = session.value
        if (!current || page.component !== 'V2/Home' || current.userId !== userId.value) return
        return current.step
    })
    const busy = ref(false)
    const failed = ref(false)

    function remember(value: HomeTourStep | MedasSetupStep | null) {
        const key = `fullparty:medas:${userId.value}`
        try {
            if (value) localStorage.setItem(key, value)
            else localStorage.removeItem(key)
        } catch { /* Storage is optional for resuming the tour. */ }
    }

    function savedStep() {
        try {
            return localStorage.getItem(`fullparty:medas:${userId.value}`)
        } catch {
            return null
        }
    }

    function resumeSetup(): MedasSetupStep {
        const saved = savedStep()
        if ((saved === 'push' || saved === 'tour') && !page.props.auth?.user?.platforms?.length) return 'platforms'
        return medasSetupSteps.find(item => item === saved) ?? 'welcome'
    }

    function resumeTour() {
        if (!userId.value || step.value) return
        const saved = savedStep()
        const current = homeTourSteps.find(item => item === saved)
        if (current) session.value = { userId: userId.value, step: current, preview: false }
    }

    function start(preview: boolean) {
        if (!userId.value) return
        session.value = { userId: userId.value, preview, step: 'character' }
        if (!preview) remember('character')
        if (page.component !== 'V2/Home') router.visit(route('dashboard'))
    }

    function goTo(next: HomeTourStep) {
        if (!session.value) return
        session.value = { ...session.value, step: next }
        if (!session.value.preview) remember(next)
    }

    function finish() {
        if (!session.value?.preview) remember(null)
        session.value = null
    }

    async function completeSetup() {
        if (busy.value) return false
        busy.value = true
        failed.value = false
        try {
            await axios.post(route('onboarding.medas.complete'))
            remember(null)
            return true
        } catch {
            failed.value = true
            return false
        } finally {
            busy.value = false
        }
    }

    return { step, busy, failed, start, resumeSetup, resumeTour, completeSetup, remember, goTo, finish }
}
