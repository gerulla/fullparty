<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useDocumentVisibility, useElementVisibility, useEventListener, usePreferredReducedMotion } from '@vueuse/core'
import axios from 'axios'
import { route } from 'ziggy-js'
import type { DashboardAccountCompletion } from '@/Types/Dashboard'
import ProfileCompletionSeal from './ProfileCompletionSeal.vue'
import ProfileSetupCard from './ProfileSetupCard.vue'
import { playSetupMotion } from './profileSetupMotion'

const props = defineProps<{ avatar: HTMLElement | null; userId: number; earned: boolean; completion?: DashboardAccountCompletion }>()
const page = usePage()
const stage = useTemplateRef('stage')
const surface = useTemplateRef('surface')
const contents = useTemplateRef('contents')
const visible = useElementVisibility(stage)
const tab = useDocumentVisibility()
const motion = usePreferredReducedMotion()
const phase = ref<'card' | 'forming' | 'pouring' | 'sealed'>('card')
const preview = ref(false)
const displayedPhase = computed(() => {
    if (preview.value) return phase.value
    if (!props.completion?.is_complete) return 'card'
    if (phase.value === 'card' && (props.earned || !props.completion.should_celebrate_completion)) return 'sealed'
    return phase.value
})
const checklist = computed(() => {
    const data = props.completion
    if (!preview.value || !data) return data
    return { ...data, is_complete: true, percent: 100, completed_count: data.total_count, items: data.items.map(item => ({ ...item, is_complete: true })) }
})
let playback: AbortController | undefined
const visit = new AbortController()
let pending = false

async function play() {
    playback?.abort()
    const controller = new AbortController()
    playback = controller
    phase.value = 'forming'
    try {
        await nextTick()
        if (controller.signal.aborted || motion.value === 'reduce' || !stage.value || !surface.value || !contents.value || !props.avatar) return
        await playSetupMotion({
            stage: stage.value, surface: surface.value, contents: contents.value, avatar: props.avatar, signal: controller.signal,
            onImpact: () => { phase.value = 'pouring' },
            onSeal: () => { phase.value = 'sealed' },
        })
    } catch (error) {
        if (!controller.signal.aborted) throw error
    } finally {
        if (playback === controller) {
            phase.value = 'sealed'
            playback = undefined
        }
    }
}

function replay() {
    preview.value = true
    return play()
}
defineExpose({ replay })

onMounted(() => {
    // A fresh visit defers the checklist. Back navigation can restore one from before the last setup step.
    if (props.completion) router.reload({ only: ['profile', 'homeAccountCompletion'] })
})
watch(() => visible.value && tab.value === 'visible' && !!props.avatar && props.completion?.should_celebrate_completion
    && !props.earned && !page.props.onboarding?.required && !preview.value, async eligible => {
    if (!eligible || pending) return
    pending = true
    try {
        const { data } = await axios.post(route('profile.setup.celebration', { user: props.userId }), {}, { signal: visit.signal })
        if (!data.completed) {
            router.reload({ only: ['homeAccountCompletion'] })
            return
        }
        if (data.play && !preview.value) await play()
        else if (!preview.value) phase.value = 'sealed'
        if (!visit.signal.aborted) router.replaceProp('profile.setup_celebrated', true)
    } catch {
        // Leave a failed claim available for the next visible visit.
    } finally {
        pending = false
    }
}, { immediate: true, flush: 'post' })

let viewportWidth = window.innerWidth
useEventListener(window, 'resize', () => {
    if (window.innerWidth !== viewportWidth) playback?.abort()
    viewportWidth = window.innerWidth
})
watch(motion, preference => { if (preference === 'reduce') playback?.abort() })
onBeforeUnmount(() => { visit.abort(); playback?.abort() })
</script>

<template>
    <div v-if="displayedPhase !== 'sealed' && (completion || !earned)" ref="stage" class="setup-stage relative" :inert="phase === 'forming' || phase === 'pouring'">
        <div ref="surface" class="rounded-2xl bg-elevation-1 shadow-sm ring-1 ring-black/5 dark:bg-elevation-3 dark:ring-white/6">
            <div ref="contents"><ProfileSetupCard :completion="checklist" /></div>
        </div>
    </div>
    <Teleport v-if="avatar && (completion?.is_complete || preview)" :to="avatar">
        <ProfileCompletionSeal :phase="displayedPhase" />
    </Teleport>
</template>

<style scoped>
.setup-stage { --setup-ink: var(--color-brand-600); }
.dark .setup-stage { --setup-ink: var(--color-brand-400); }
</style>
