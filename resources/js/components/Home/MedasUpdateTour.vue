<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef } from 'vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import { useMedasTour } from '@/composables/useMedasTour'
import { medasSetupSteps as steps, type MedasSetupStep } from '@/Types/V2Home'
import type { PlayerPlatform } from '@/Types/Settings'
import GamePlatformPicker from '@/components/Settings/GamePlatformPicker.vue'
import DevicePushControl from '@/components/Settings/DevicePushControl.vue'
import welcomeArt from '@/assets/onboarding/welcome-party.webp'

const props = defineProps<{ preview?: boolean }>()
const emit = defineEmits<{ finished: [] }>()
const { t } = useI18n()
const page = usePage<{ auth: { user: { platforms: PlayerPlatform[] } } }>()
const { start, resumeSetup, remember, completeSetup, busy, failed } = useMedasTour()
const open = ref(true)
const step = ref<MedasSetupStep>(props.preview ? 'welcome' : resumeSetup())
const index = computed(() => steps.indexOf(step.value))
const prefix = computed(() => `medas_tour.${step.value}.`)
const icons = { welcome: 'i-lucide-sparkles', platforms: 'i-lucide-gamepad-2', push: 'i-lucide-bell-ring', tour: 'i-lucide-map' }
const form = useForm({ platforms: props.preview ? [] : [...(page.props.auth.user.platforms ?? [])] })
const pushControl = useTemplateRef('pushControl')
const heading = useTemplateRef('heading')
const waiting = computed(() => busy.value || form.processing || pushControl.value?.busy)
const starting = ref(false)

function show(next: MedasSetupStep) {
    step.value = next
    failed.value = false
    form.clearErrors()
    if (!props.preview) remember(next)
    nextTick(() => heading.value?.focus())
}

function advance() {
    if (waiting.value) return
    if (step.value === 'tour') {
        void finishSetup(true)
        return
    }
    if (step.value === 'platforms' && !form.platforms.length) return
    if (step.value === 'platforms' && !props.preview && form.isDirty) {
        form.put(route('settings.platforms'), {
            preserveScroll: true,
            preserveState: true,
            only: ['auth', 'profile', 'homeAccountCompletion'],
            onSuccess: () => show('push'),
        })
        return
    }
    show(steps[index.value + 1])
}

async function finishSetup(takeTour: boolean) {
    if (waiting.value) return
    starting.value = takeTour
    if (!props.preview && !(await completeSetup())) return
    open.value = false
}

function afterLeave() {
    if (starting.value) start(Boolean(props.preview))
    if (!props.preview) router.replaceProp('auth.user.medas_tour_pending', false)
    emit('finished')
}
</script>

<template>
    <UModal v-model:open="open" :dismissible="Boolean(preview)" :close="false"
        :title="t(prefix + 'title')" :description="t(prefix + 'intro')"
        :ui="{ content: 'w-[calc(100%-1.5rem)] max-w-lg max-h-[92dvh] overflow-hidden rounded-3xl divide-y-0 bg-elevation-1 dark:bg-elevation-3 shadow-2xl',
            header: 'sr-only', body: 'min-h-0 overflow-y-auto p-0 sm:p-0',
            footer: 'shrink-0 flex-col items-stretch gap-4 px-5 pt-0 pb-5 sm:px-7 sm:pt-0 sm:pb-6' }"
        @after:leave="afterLeave">
        <template #body>
            <img v-if="step === 'welcome'" :src="welcomeArt" alt="" width="1683" height="864"
                class="max-h-[32dvh] w-full object-cover" />
            <div class="p-5 sm:p-7">
                <p class="flex items-center gap-2 text-sm font-semibold text-brand-700 dark:text-brand-300">
                    <UIcon :name="icons[step]" class="size-4" />{{ t('medas_tour.release') }}
                </p>
                <h2 :key="step" ref="heading" tabindex="-1" class="mt-2 text-balance text-2xl font-bold tracking-tight text-highlighted outline-none">{{ t(prefix + 'title') }}</h2>
                <p class="mt-2 text-pretty text-base/6 text-toned">{{ t(prefix + 'intro') }}</p>
                <p v-if="step === 'welcome'" class="mt-3 text-base/6 text-default">{{ t('medas_tour.welcome.preferences') }}</p>
                <GamePlatformPicker v-else-if="step === 'platforms'" v-model="form.platforms"
                    :disabled="form.processing" class="mt-5 sm:grid-cols-3" />
                <KeepAlive>
                    <DevicePushControl v-if="step === 'push'" ref="pushControl" :preview="preview" hide-description class="mt-5" />
                </KeepAlive>
                <p v-if="form.hasErrors" role="alert" class="mt-3 text-sm text-error">{{ Object.values(form.errors)[0] }}</p>
                <p v-if="failed" role="alert" class="mt-3 text-sm text-error">{{ t('medas_tour.retry') }}</p>
            </div>
        </template>
        <template #footer>
            <div class="flex items-center justify-between gap-3 text-xs text-muted">
                <span aria-live="polite">{{ t('dashboard.onboarding.step_count', { current: index + 1, total: steps.length }) }}</span>
                <span v-if="preview">{{ t('dashboard.preview.onboarding_local') }}</span>
            </div>
            <div aria-hidden="true" class="-mt-2 flex gap-1.5">
                <span v-for="(_, i) in steps" :key="i" class="h-1 flex-1 rounded-full"
                    :class="i <= index ? 'bg-brand-700 dark:bg-brand-400' : 'bg-elevation-4 dark:bg-elevation-6'" />
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <UButton v-if="index > 0" color="neutral" variant="ghost" icon="i-lucide-arrow-left" class="min-h-10 rounded-full"
                    :label="t('general.back')" :disabled="waiting" @click="show(steps[index - 1])" />
                <div class="ms-auto flex items-center gap-2" :class="{ 'w-full': step === 'welcome' }">
                    <UButton v-if="step === 'tour'" color="neutral" variant="ghost" class="min-h-10 rounded-full"
                        :label="t('medas_tour.skip')" :loading="busy && !starting" :disabled="waiting" @click="finishSetup(false)" />
                    <UButton color="neutral" trailing-icon="i-lucide-arrow-right" :loading="form.processing || (busy && starting)"
                        :disabled="waiting || (step === 'platforms' && !form.platforms.length)"
                        :label="step === 'tour' ? t('medas_tour.start') : t('general.continue')"
                        class="min-h-10 rounded-full bg-brand-700 px-5 font-semibold text-white hover:bg-brand-800 dark:bg-brand-400 dark:text-neutral-950 dark:hover:bg-brand-300"
                        :class="{ 'min-h-11 w-full justify-center': step === 'welcome' }" @click="advance" />
                </div>
            </div>
        </template>
    </UModal>
</template>
