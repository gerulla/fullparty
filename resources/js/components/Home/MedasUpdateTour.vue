<script setup lang="ts">
import { computed, nextTick, ref, useId } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { route } from 'ziggy-js'
import welcomeArt from '@/assets/onboarding/welcome-party.webp'
import DevicePushControl from '@/components/Settings/DevicePushControl.vue'

const props = defineProps<{ preview?: boolean }>()
const emit = defineEmits<{ finished: [] }>()
const page = usePage()
const { t } = useI18n()
const steps = [
    { key: 'welcome', icon: 'i-lucide-sparkles', rows: [], moved: false },
    { key: 'runs', icon: 'i-lucide-calendar-days', rows: ['i-lucide-search', 'i-lucide-bookmark'], moved: true },
    { key: 'applications', icon: 'i-lucide-ticket', rows: ['i-lucide-file-pen-line', 'i-lucide-tickets'], moved: true },
    { key: 'groups', icon: 'i-lucide-users-round', rows: ['i-lucide-calendar-days', 'i-lucide-contact-round', 'i-lucide-shield-check'], moved: true },
    { key: 'profile', icon: 'i-lucide-contact-round', rows: ['i-lucide-image', 'i-lucide-eye'], moved: false },
    { key: 'push', icon: 'i-lucide-bell-ring', rows: [], moved: false },
    { key: 'feedback', icon: 'ic:baseline-discord', rows: [], moved: false },
] as const
const index = ref(0)
const step = computed(() => steps[index.value])
const prefix = computed(() => 'medas_tour.' + step.value.key + '.')
const last = computed(() => index.value === steps.length - 1)
const open = ref(true)
const busy = ref(false)
const failed = ref(false)
const body = ref<HTMLElement | null>(null)
const heading = ref<HTMLElement | null>(null)
const titleId = useId()
const introId = useId()

async function move(direction: -1 | 1) {
    if (busy.value) return
    index.value = Math.max(0, Math.min(steps.length - 1, index.value + direction))
    failed.value = false
    await nextTick()
    body.value?.scrollTo(0, 0)
    heading.value?.focus({ preventScroll: true })
}

async function finish() {
    if (busy.value || !last.value) return
    if (props.preview) {
        open.value = false
        return
    }
    busy.value = true
    failed.value = false
    try {
        await axios.post(route('onboarding.medas.complete'))
        open.value = false
        router.replaceProp('auth.user.medas_tour_pending', false)
    } catch {
        failed.value = true
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <UModal :open="open" :dismissible="false" :close="false"
        :content="{ 'aria-labelledby': titleId, 'aria-describedby': introId }"
        :ui="{ content: 'w-[calc(100%-1.5rem)] max-w-xl max-h-[90dvh] overflow-hidden divide-y-0 rounded-3xl bg-elevation-1 text-default shadow-2xl dark:bg-elevation-3' }"
        @after:leave="preview && emit('finished')">
        <template #content>
            <div ref="body" class="min-h-0 overflow-y-auto overscroll-contain">
                <img v-if="index === 0" :src="welcomeArt" alt="" width="1120" height="560"
                    class="h-[clamp(7rem,22dvh,12rem)] w-full object-cover object-center" />
                <div class="px-5 pt-5 pb-1 sm:px-8 sm:pt-7">
                    <div class="flex items-center justify-between gap-3 text-xs font-semibold">
                        <span class="flex items-center gap-2 text-brand-700 dark:text-brand-300">
                            <UIcon :name="step.icon" class="size-4" />{{ t('medas_tour.release') }}
                        </span>
                        <span class="text-muted">{{ t('dashboard.onboarding.step_count', { current: index + 1, total: steps.length }) }}</span>
                    </div>
                    <h2 :id="titleId" ref="heading" tabindex="-1" class="mt-3 text-balance text-2xl leading-tight font-bold tracking-tight text-highlighted outline-none sm:text-3xl">
                        {{ t(prefix + 'title') }}
                    </h2>
                    <p :id="introId" class="mt-2 text-pretty text-base/6 text-default">{{ t(prefix + 'intro') }}</p>

                    <div v-if="step.moved" class="mt-5 grid gap-2 rounded-xl bg-elevation-2 px-4 py-3 text-sm dark:bg-elevation-4">
                        <div class="grid grid-cols-[5rem_1fr] items-baseline gap-2">
                            <span class="text-muted">{{ t('medas_tour.before') }}</span>
                            <span>{{ t(prefix + 'old') }}</span>
                        </div>
                        <div class="grid grid-cols-[5rem_1fr] items-baseline gap-2">
                            <span class="font-medium text-brand-700 dark:text-brand-300">{{ t('medas_tour.now') }}</span>
                            <strong class="font-semibold text-highlighted">{{ t(prefix + 'new') }}</strong>
                        </div>
                    </div>
                    <ul v-if="step.rows.length" class="mt-5 space-y-4">
                        <li v-for="(icon, i) in step.rows" :key="icon" class="flex items-start gap-3">
                            <UIcon :name="icon" class="mt-0.5 size-5 shrink-0 text-brand-700 dark:text-brand-300" />
                            <div>
                                <h3 class="font-semibold leading-5 text-highlighted">{{ t(prefix + 'rows.' + i + '.title') }}</h3>
                                <p class="mt-1 text-sm/5 text-muted">{{ t(prefix + 'rows.' + i + '.body') }}</p>
                            </div>
                        </li>
                    </ul>
                    <p v-if="index === 0" class="mt-4 text-sm/5 text-muted">{{ t(prefix + 'home') }}</p>
                    <UButton v-if="step.key === 'groups'" :href="route('legal.privacy')" target="_blank" rel="noopener noreferrer"
                        color="neutral" variant="link" trailing-icon="i-lucide-arrow-up-right" class="mt-2" :label="t('group_api_consent.privacy')" />
                    <DevicePushControl v-if="step.key === 'push'" :preview="preview" class="mt-5" />
                    <div v-if="last" class="mt-5 space-y-3 rounded-2xl bg-elevation-2 p-4 dark:bg-elevation-4">
                        <p class="text-sm/5">{{ t(prefix + 'tip') }}</p>
                        <UButton v-if="page.props.site_links?.discord" :href="page.props.site_links.discord" target="_blank" rel="noopener noreferrer"
                            color="neutral" variant="soft" icon="ic:baseline-discord" trailing-icon="i-lucide-arrow-up-right"
                            class="min-h-10 rounded-lg bg-brand-100 px-4 text-brand-800 hover:bg-brand-200 dark:bg-brand-400/15 dark:text-brand-200 dark:hover:bg-brand-400/25"
                            :label="t(prefix + 'discord')" />
                        <p v-else class="text-sm text-muted">{{ t(prefix + 'unavailable') }}</p>
                    </div>
                    <p v-if="failed" role="alert" class="mt-4 text-sm font-medium text-error">{{ t('medas_tour.retry') }}</p>
                </div>
            </div>
            <footer class="shrink-0 px-5 pt-5 pb-5 sm:px-8 sm:pt-6 sm:pb-6">
                <div aria-hidden="true" class="mb-4 flex gap-1.5">
                    <span v-for="(_, i) in steps" :key="i" class="h-1 flex-1 rounded-full motion-safe:transition-colors"
                        :class="i <= index ? 'bg-brand-700 dark:bg-brand-400' : 'bg-elevation-4 dark:bg-elevation-6'" />
                </div>
                <div class="flex items-center justify-between gap-3">
                    <UButton v-if="index" icon="i-lucide-arrow-left" color="neutral" variant="ghost" :disabled="busy"
                        class="min-h-10 rounded-full" :label="t('general.back')" @click="move(-1)" />
                    <UButton color="neutral" :trailing-icon="last ? 'i-lucide-check' : 'i-lucide-arrow-right'" :loading="busy"
                        class="ms-auto min-h-10 rounded-full bg-brand-700 px-5 font-semibold text-white hover:bg-brand-800 dark:bg-brand-400 dark:text-black dark:hover:bg-brand-300"
                        :label="last ? t('medas_tour.finish') : index === 0 ? t('medas_tour.start') : t('general.continue')"
                        @click="last ? finish() : move(1)" />
                </div>
            </footer>
        </template>
    </UModal>
</template>
