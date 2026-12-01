<script setup lang="ts">
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useWelcomeOnboarding } from '@/composables/useWelcomeOnboarding'
import OnboardingWelcomePanel from './OnboardingWelcomePanel.vue'
import GamePlatformPicker from '@/components/Settings/GamePlatformPicker.vue'
import ProfileImageFields from '@/components/Profile/ProfileImageFields.vue'

const props = defineProps<{ preview?: boolean }>()
const emit = defineEmits<{ previewClosed: [] }>()
const { t } = useI18n()
const prefix = 'dashboard.onboarding_v2.'
const { steps, index, step, open, saving, errors, name, platforms, email, connected, photo, cover, chooseImage, move, complete } = useWelcomeOnboarding(Boolean(props.preview))
const isWelcome = computed(() => step.value === 'welcome')
const canContinue = computed(() => {
    if (step.value === 'platforms') return platforms.value.length > 0
    if (step.value === 'profile') return !errors.value.profile_picture && !errors.value.background_image
    return true
})
const features = [
    { key: 'groups', icon: 'i-lucide-users-round' },
    { key: 'runs', icon: 'i-lucide-calendar-days' },
    { key: 'statics', icon: 'i-lucide-shield' },
]
const nextStepsId = useId()
const actions = [
    { key: 'discord', icon: 'ic:baseline-discord', to: 'discord-app.user.redirect' },
    { key: 'character', icon: 'i-lucide-contact-round', to: 'characters.create' },
    { key: 'groups', icon: 'i-lucide-search', to: 'groups.index' },
]
const remainingError = computed(() => Object.entries(errors.value)
    .find(([field]) => !['name', 'background_image', 'profile_picture'].includes(field))?.[1])
</script>

<template>
    <UModal v-model:open="open" :dismissible="Boolean(preview)" :close="preview ? { color: 'neutral', variant: 'ghost' } : false"
        :title="t(prefix + step + '.title')" :description="t(prefix + step + '.hint')"
        :ui="{
            content: 'w-[calc(100%-1.5rem)] max-w-lg max-h-[92dvh] overflow-hidden divide-y-0 rounded-3xl bg-elevation-1 shadow-2xl dark:bg-elevation-3',
            header: isWelcome ? 'absolute end-3 top-3 z-10 min-h-0 p-0 sm:px-0' : 'shrink-0 items-start px-5 pt-6 pb-0 sm:px-7 sm:pt-7 sm:pb-0',
            title: 'text-2xl font-bold tracking-tight text-highlighted',
            description: 'mt-1.5 text-sm leading-relaxed text-muted',
            body: isWelcome ? 'min-h-0 overflow-y-auto p-0 sm:p-0' : 'min-h-0 overflow-y-auto px-5 py-5 sm:px-7 sm:py-6',
            footer: ['shrink-0 flex-col items-stretch gap-4 px-5 pb-5 sm:px-7 sm:pb-6', isWelcome ? 'pt-5 sm:pt-6' : 'pt-1 sm:pt-1'],
        }"
        @after:leave="preview && emit('previewClosed')">
        <template v-if="isWelcome" #header="{ close }">
            <UButton v-if="preview" color="neutral" variant="ghost" square icon="i-lucide-x" :aria-label="t('general.close')"
                class="size-9 justify-center rounded-full bg-black/65 text-white hover:bg-black/85" @click="close" />
        </template>
        <template #body>
            <OnboardingWelcomePanel v-if="isWelcome" />

            <div v-else-if="step === 'profile'" class="space-y-4">
                <ProfileImageFields :name="name" :photo="photo" :cover="cover" :error="errors.profile_picture || errors.background_image"
                    @change="chooseImage" @invalid="(field, message) => errors[field] = message" />
                <UFormField :label="t('general.name')" :error="errors.name">
                    <UInput v-model="name" :maxlength="255" autocomplete="nickname" class="w-full" :ui="{ base: 'rounded-lg' }" @update:model-value="delete errors.name" />
                </UFormField>
            </div>

            <GamePlatformPicker v-else-if="step === 'platforms'" v-model="platforms" />

            <div v-else-if="step === 'email'" class="flex items-center gap-3 rounded-2xl bg-elevation-2 p-4 dark:bg-elevation-4">
                <UIcon name="i-lucide-mail" class="size-6 shrink-0 text-brand-700 dark:text-brand-300" />
                <USwitch v-model="email" :label="t(prefix + 'receive_email')" :description="t(prefix + 'email_detail')"
                    color="brand" class="flex-1 [--ui-brand:var(--color-brand-700)] dark:[--ui-brand:var(--color-brand-400)]"
                    :ui="{ root: 'flex-row-reverse items-center justify-between gap-4', wrapper: 'ms-0', label: 'font-semibold text-highlighted' }" />
            </div>

            <ul v-else-if="step === 'overview'" class="divide-y divide-muted rounded-2xl bg-elevation-2 px-4 dark:bg-elevation-4">
                <li v-for="feature in features" :key="feature.key" class="flex items-start gap-3 py-4">
                    <UIcon :name="feature.icon" class="mt-0.5 size-5 shrink-0 text-brand-700 dark:text-brand-300" />
                    <div><p class="flex items-center gap-2 font-semibold text-highlighted">{{ t(prefix + 'features.' + feature.key + '.title') }}
                        <UBadge v-if="feature.key === 'statics'" color="neutral" variant="soft" size="sm" class="rounded-full">{{ t(prefix + 'tba') }}</UBadge>
                    </p><p class="mt-0.5 text-sm text-muted">{{ t(prefix + 'features.' + feature.key + '.hint') }}</p></div>
                </li>
            </ul>

            <div v-else-if="step === 'next'" class="grid gap-2">
                <button v-for="action in actions" :key="action.key" type="button" :disabled="saving || (action.key === 'discord' && connected)"
                    :aria-label="t(prefix + 'actions.' + action.key + '.label')" :aria-describedby="nextStepsId + '-' + action.key"
                    class="flex min-h-14 items-center gap-3 rounded-xl bg-elevation-2 px-4 py-3 text-start transition-colors enabled:hover:bg-brand-50 focus-visible:outline-brand-400 dark:bg-elevation-4 dark:enabled:hover:bg-elevation-5"
                    @click="complete(action.to)">
                    <UIcon :name="action.icon" class="size-5 shrink-0 text-brand-700 dark:text-brand-300" />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-highlighted">{{ t(prefix + 'actions.' + action.key + '.label') }}</span>
                        <span :id="nextStepsId + '-' + action.key" class="mt-0.5 block text-sm leading-snug text-muted">
                            {{ action.key === 'discord' && connected ? t('dashboard.onboarding.steps.discord.connected_description') : t(prefix + 'actions.' + action.key + '.hint') }}
                        </span>
                    </span>
                    <UIcon :name="action.key === 'discord' && connected ? 'i-lucide-circle-check' : 'i-lucide-arrow-up-right'" class="size-4 shrink-0 text-muted" />
                </button>
            </div>

            <p v-if="remainingError" role="alert" class="mt-3 rounded-lg bg-error/10 px-3 py-2 text-sm text-error" :class="{ 'mx-5 sm:mx-7': isWelcome }">{{ remainingError }}</p>
        </template>

        <template #footer>
            <div class="flex items-center justify-between gap-3 text-xs text-muted">
                <span aria-live="polite" aria-atomic="true">{{ t('dashboard.onboarding.step_count', { current: index + 1, total: steps.length }) }}</span>
                <span v-if="preview">{{ t('dashboard.preview.onboarding_local') }}</span>
            </div>
            <div aria-hidden="true" class="-mt-2 flex gap-1.5">
                <span v-for="(_, i) in steps" :key="i" class="h-1 flex-1 rounded-full"
                    :class="i <= index ? 'bg-brand-700 dark:bg-brand-400' : 'bg-elevation-4 dark:bg-elevation-6'" />
            </div>
            <div class="flex items-center gap-2">
                <UButton v-if="index > 0" color="neutral" variant="ghost" icon="i-lucide-arrow-left" :disabled="saving"
                    class="rounded-lg" :label="t('general.back')" @click="move(-1)" />
                <div class="ms-auto flex items-center gap-2" :class="{ 'w-full': isWelcome }">
                    <UButton v-if="step === 'profile'" color="neutral" variant="ghost" class="rounded-lg" :disabled="saving" :label="t(prefix + 'skip')" @click="move(1, true)" />
                    <UButton color="neutral" :trailing-icon="step === 'next' ? 'i-lucide-check' : 'i-lucide-arrow-right'" :loading="saving" :disabled="!canContinue"
                        class="min-h-10 rounded-full bg-brand-700 px-5 font-semibold text-white hover:bg-brand-800 dark:bg-brand-400 dark:text-black dark:hover:bg-brand-300"
                        :class="{ 'min-h-11 w-full justify-center': isWelcome }"
                        :label="isWelcome ? t(prefix + 'welcome.start') : step === 'next' ? t(prefix + 'complete') : t('general.continue')" @click="step === 'next' ? complete() : move(1)" />
                </div>
            </div>
        </template>
    </UModal>
</template>
