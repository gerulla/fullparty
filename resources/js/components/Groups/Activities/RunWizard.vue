<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { useMediaQuery } from '@vueuse/core'
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import RunEncounterLibrary from '@/components/Groups/Activities/RunEncounterLibrary.vue'
import RunCreationDetails from '@/components/Groups/Activities/RunCreationDetails.vue'
import RunCreationAccess from '@/components/Groups/Activities/RunCreationAccess.vue'
import RunAccessNotice from '@/components/Groups/Activities/RunAccessNotice.vue'
import RunCreationRequirements from '@/components/Groups/Activities/RunCreationRequirements.vue'
import RunCreationSchedule from '@/components/Groups/Activities/RunCreationSchedule.vue'
import RunCreationJoining from '@/components/Groups/Activities/RunCreationJoining.vue'
import RunCreationSummary from '@/components/Groups/Activities/RunCreationSummary.vue'
import { useRunCreation } from '@/composables/useRunCreation'
import type { RunWizardPage } from '@/Types/RunCreation'

const props = defineProps<{ page: RunWizardPage }>()
const { t } = useI18n()
const { group, activityTypes, activityOptions } = props.page
const creation = 'prefilledStartsAt' in props.page ? props.page : null
const editor = useRunCreation(props.page)
const pageTitle = computed(() => t(editor.run ? 'groups.activities.edit.title' : 'groups.activities.create.title'))
const stepLabel = (key: string) => t(`groups.activities.create.steps.${key}.title`)
const heading = computed(() => editor.activeStep === 'activity' ? t('groups.activities.create.library.choose') : stepLabel(editor.activeStep))
const nextLabel = computed(() => editor.activeStep === 'miscellaneous' ? t('groups.activities.create.navigation.review') : t('general.continue'))
const stepTitle = ref<HTMLElement>()
const summaryOpen = ref(false)
const desktop = useMediaQuery('(min-width: 80rem)')
watch(desktop, wide => { if (wide) summaryOpen.value = false })
watch(() => editor.step, async () => {
    summaryOpen.value = false
    await nextTick()
    stepTitle.value?.focus({ preventScroll: true })
    if (stepTitle.value && stepTitle.value.getBoundingClientRect().top < 120) {
        stepTitle.value.scrollIntoView({ block: 'start' })
    }
})
</script>

<template>
    <Head :title="pageTitle" />
    <div class="mx-auto w-full max-w-[96rem] dark:[--ui-primary:var(--color-brand-400)]" :class="editor.isLastStep ? 'pb-4' : 'pb-24 xl:pb-4'">
        <nav v-if="editor.run || activityTypes.length" :aria-label="pageTitle" class="mx-auto mb-6 max-w-4xl sm:mb-10">
            <ol class="flex items-center">
                <li v-for="(key, index) in editor.steps" :key="key" class="flex min-w-0 flex-auto items-center last:flex-none">
                    <button type="button" class="flex min-h-11 min-w-8 items-center justify-center gap-1 rounded-lg text-start text-xs font-medium focus-visible:outline-2 focus-visible:outline-primary sm:gap-2 sm:text-sm"
                        :class="index === editor.step ? 'text-primary' : 'text-muted'" :aria-current="index === editor.step ? 'step' : undefined"
                        :disabled="index > editor.visited || editor.form.processing" @click="editor.goTo(index)">
                        <span class="grid size-5 shrink-0 place-items-center rounded-full text-xs font-bold sm:size-7"
                            :class="index <= editor.step ? 'bg-primary text-inverted' : 'ring-1 ring-inset ring-default'">
                            <UIcon v-if="index < editor.step" name="i-lucide-check" class="size-3.5" /><template v-else>{{ index + 1 }}</template>
                        </span>
                        <span :class="index === editor.step ? 'max-sm:sr-only' : 'max-lg:sr-only'">{{ stepLabel(key) }}</span>
                    </button>
                    <span v-if="index < editor.steps.length - 1" aria-hidden="true" class="mx-1 h-px flex-1 bg-elevation-7 sm:mx-3" />
                </li>
            </ol>
        </nav>
        <UAlert v-if="creation && !activityTypes.length" color="warning" variant="subtle" icon="i-lucide-calendar-off" class="rounded-xl"
            :title="t('groups.activities.create.no_types_title')" :description="t('groups.activities.create.no_types_description')" />
        <div v-else :class="editor.isLastStep ? 'mx-auto w-full max-w-3xl' : 'grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_20rem] 2xl:grid-cols-[minmax(0,1fr)_23rem]'">
            <div class="min-w-0">
                <h1 ref="stepTitle" tabindex="-1" class="mb-5 scroll-mt-36 text-2xl font-bold tracking-tight text-highlighted outline-none sm:text-3xl">{{ editor.run && editor.step === 0 ? pageTitle : heading }}</h1>
                <p v-if="editor.run?.is_recurring && editor.step === 0" class="mb-5 text-sm text-muted">{{ t('groups.activities.edit.occurrence_only') }}</p>
                <UAlert v-if="Object.keys(editor.form.errors).length" role="alert" color="error" variant="subtle" icon="i-lucide-circle-alert"
                    class="mb-4 rounded-lg" :title="Object.values(editor.form.errors).filter(Boolean).join(' ')" />
                <RunEncounterLibrary v-if="creation" v-show="editor.activeStep === 'activity'" :activities="activityTypes" :difficulties="creation.difficulties" :group-slug="group.slug" :editor="editor" />
                <RunCreationDetails v-if="editor.activeStep === 'info'" :editor="editor" />
                <RunCreationAccess v-if="editor.activeStep === 'access'" :editor="editor" />
                <RunCreationSchedule v-if="editor.activeStep === 'schedule'" :editor="editor" />
                <RunCreationJoining v-if="editor.activeStep === 'joining'" :editor="editor" :group-invite="page.groupDiscordInvite"
                    :can-save-defaults="creation?.canSaveJoiningDefaults ?? false" />
                <RunCreationRequirements v-if="editor.activeStep === 'miscellaneous'" :editor="editor" :options="activityOptions" />
                <section v-if="editor.isLastStep" :aria-label="t('groups.activities.create.library.summary')" class="rounded-2xl bg-elevation-1 p-5 shadow-sm sm:p-8 dark:bg-elevation-3">
                    <RunCreationSummary :editor="editor" full />
                    <RunAccessNotice v-if="editor.run" :editor="editor" />
                    <div class="mt-6 flex flex-col gap-2 border-t border-default pt-5 sm:flex-row-reverse sm:items-center sm:gap-4">
                        <UButton :label="t(editor.run ? 'groups.activities.edit.submit' : 'groups.activities.create.submit')" :icon="editor.run ? 'i-lucide-save' : 'i-lucide-calendar-plus'" size="xl"
                            class="min-h-12 flex-1 justify-center rounded-lg" :loading="editor.form.processing" @click="editor.advance" />
                        <UButton :label="t('groups.activities.create.navigation.previous_step')" icon="i-lucide-arrow-left" color="neutral" variant="ghost" size="lg"
                            class="min-h-11 justify-center rounded-lg" :disabled="editor.form.processing" @click="editor.goTo(editor.step - 1)" />
                    </div>
                </section>
            </div>
            <aside v-if="!editor.isLastStep" class="fixed inset-x-0 bottom-0 z-30 bg-elevation-1 px-4 pt-3 pb-[max(.75rem,env(safe-area-inset-bottom))] shadow-[0_-4px_20px_#0002] xl:sticky xl:inset-x-auto xl:top-[calc(var(--ui-header-height,4rem)+1rem)] xl:z-auto xl:rounded-2xl xl:p-5 xl:shadow-md dark:bg-elevation-3">
                <div class="hidden xl:block">
                    <h2 class="mb-4 text-sm font-semibold text-muted">{{ t(editor.activeStep === 'miscellaneous' ? 'groups.activities.create.library.summary' : 'groups.activities.create.library.selected') }}</h2>
                    <RunCreationSummary :editor="editor" :full="editor.activeStep === 'miscellaneous'" />
                </div>
                <div class="flex items-center justify-between gap-3 xl:mt-5 xl:border-t xl:border-default xl:pt-4">
                    <button type="button" class="flex min-h-11 min-w-0 items-center gap-2 rounded-lg text-left xl:hidden"
                        aria-haspopup="dialog" :aria-expanded="summaryOpen" :aria-label="t('groups.activities.create.library.summary') + ' · ' + editor.title"
                        @click="summaryOpen = true">
                        <img v-if="editor.artwork" :src="editor.artwork" alt="" class="size-10 shrink-0 rounded-md object-cover" />
                        <span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ editor.title }}</span>
                            <span class="block truncate text-xs text-muted">{{ t('groups.activities.create.library.summary') }}</span></span>
                        <UIcon name="i-lucide-chevron-up" class="size-4 shrink-0 text-muted" />
                    </button>
                    <UButton v-if="editor.step > 0" :label="t('groups.activities.create.navigation.previous_step')" icon="i-lucide-arrow-left" variant="ghost" color="neutral"
                        class="hidden rounded-lg xl:inline-flex" :disabled="editor.form.processing" @click="editor.goTo(editor.step - 1)" />
                    <UButton :label="nextLabel" trailing-icon="i-lucide-arrow-right" size="lg"
                        class="min-h-11 shrink-0 justify-center rounded-lg px-4 xl:grow" :loading="editor.form.processing"
                        :disabled="!editor.stepValid[editor.activeStep] || editor.form.processing" @click="editor.advance" />
                </div>
            </aside>
        </div>
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
            <UButton v-if="editor.step === 0" :to="editor.run ? route('groups.dashboard.activities.show', { group: group.slug, activity: editor.run.id }) : route('groups.dashboard.activities.index', { group: group.slug })" :label="t(editor.run ? 'groups.activities.edit.back' : 'groups.activities.create.back')"
                color="neutral" variant="ghost" icon="i-lucide-arrow-left" class="min-h-11 rounded-lg" />
            <UButton v-else-if="!editor.isLastStep" :label="t('groups.activities.create.navigation.previous_step')"
                color="neutral" variant="ghost" icon="i-lucide-arrow-left" class="min-h-11 rounded-lg xl:hidden"
                :disabled="editor.form.processing" @click="editor.goTo(editor.step - 1)" />
            <UButton v-if="creation" :to="route('groups.dashboard.activities.create', { group: group.slug, legacy: 1, starts_at: creation.prefilledStartsAt })"
                :label="t('groups.activities.create.library.previous_form')" color="neutral" variant="link" size="sm" class="ms-auto" />
        </div>
        <UDrawer v-model:open="summaryOpen" :title="t('groups.activities.create.library.summary')" :ui="{ content: 'rounded-t-2xl dark:[--ui-primary:var(--color-brand-400)]', container: 'mx-auto w-full max-w-2xl', body: 'overflow-y-auto' }">
            <template #body><RunCreationSummary :editor="editor" full /></template>
            <template #footer><UButton :label="t('general.close')" color="neutral" variant="soft" class="min-h-11 justify-center rounded-lg" @click="summaryOpen = false" /></template>
        </UDrawer>
    </div>
</template>
