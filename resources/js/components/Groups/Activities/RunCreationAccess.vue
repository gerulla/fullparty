<script setup lang="ts">
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import RunCreationChoiceSection from './RunCreationChoiceSection.vue'
import RunAccessNotice from './RunAccessNotice.vue'
import ExternalRunNotice from './ExternalRunNotice.vue'
import type { RunCreationEditor } from '@/composables/useRunCreation'

const props = defineProps<{ editor: RunCreationEditor }>()
const { form } = props.editor
const { t } = useI18n()
const page = usePage()
const discordUrl = computed(() => page.props.site_links?.discord)
const copy = (key: string) => t(`groups.activities.create.choices.${key}`)
// Only saved access is permanent. A host can still undo a selection before saving.
const scheduledRun = computed(() => props.editor.run?.status === 'draft' ? null : props.editor.run)
const audience = computed({
    get: () => form.is_public ? 'public' : 'members',
    set: value => props.editor.setPublic(value === 'public'),
})
const joinMethod = computed({
    get: () => form.externally_managed ? 'external' : form.needs_application ? 'apply' : 'choose',
    set: value => {
        form.externally_managed = value === 'external'
        form.needs_application = value !== 'choose'
        if (form.externally_managed) form.allow_guest_applications = false
    },
})
const audiences = computed(() => [
    { value: 'public', label: copy('everyone'), description: copy('everyone_help'), icon: 'i-lucide-globe' },
    { value: 'members', label: t('groups.activities.create.fields.visibility.members_only'), description: copy('members_help'), icon: 'i-lucide-users-round', disabled: scheduledRun.value?.is_public },
])
const methods = computed(() => [
    { value: 'apply', label: copy('apply'), description: copy('apply_help'), icon: 'i-lucide-file-check-2' },
    { value: 'choose', label: copy('choose'), description: copy('choose_help'), icon: 'i-lucide-layout-grid' },
    { value: 'external', label: t('external_runs.apply'), description: t('external_runs.method_help'), icon: 'i-lucide-external-link' },
])
const statuses = computed(() => [
    { value: 'draft', label: t('groups.activities.statuses.draft'), description: copy('draft_help'), icon: 'i-lucide-pencil-line' },
    { value: 'scheduled', label: t('groups.activities.statuses.scheduled'), description: copy('scheduled_help'), icon: 'i-lucide-calendar-check' },
])
</script>

<template>
    <div class="space-y-4">
        <RunCreationChoiceSection v-if="!editor.run" v-model="joinMethod" :title="copy('method')" :options="methods" :error="form.errors.needs_application" />
        <section v-if="form.externally_managed" class="rounded-2xl bg-elevation-1 p-4 sm:p-6 dark:bg-elevation-3">
            <UFormField :label="t('external_runs.signup_url')" required :error="form.errors.external_signup_url">
                <template #hint><ExternalRunNotice /></template>
                <UInput v-model="form.external_signup_url" type="url" icon="i-lucide-link" placeholder="https://…" class="w-full" />
            </UFormField>
            <div v-if="discordUrl" class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-default pt-3">
                <p class="min-w-0 flex-1 basis-64 text-sm leading-relaxed text-muted">{{ t('external_runs.approval_help') }}</p>
                <UButton :to="discordUrl" external target="_blank" rel="noopener noreferrer" color="neutral" variant="outline"
                    size="sm" icon="i-lucide-message-circle" :label="t('external_runs.request_approval')" />
            </div>
        </section>
        <RunCreationChoiceSection v-model="audience" :title="copy('audience')" :options="audiences" :error="form.errors.is_public">
            <div v-if="form.is_public && !form.externally_managed" class="relative mt-3 flex items-center gap-3 rounded-xl border border-default px-4 py-3.5">
                <UIcon name="i-lucide-user-round-plus" class="size-6 shrink-0 text-muted" aria-hidden="true" />
                <USwitch v-model="form.allow_guest_applications" :label="copy('guests')" :disabled="scheduledRun?.allow_guest_applications"
                    :description="t('groups.activities.create.fields.allow_guest_applications.help')"
                    class="min-w-0 flex-1 flex-row-reverse items-center gap-3"
                    :ui="{ wrapper: 'ms-0 flex-1', label: 'font-semibold after:absolute after:inset-0 ' + (scheduledRun?.allow_guest_applications ? 'cursor-not-allowed' : 'cursor-pointer'), container: 'relative z-10 shrink-0' }" />
            </div>
            <p v-if="form.is_public && form.errors.allow_guest_applications" role="alert" class="mt-2 text-sm text-error">{{ form.errors.allow_guest_applications }}</p>
            <RunAccessNotice v-if="editor.run" :editor="editor" />
        </RunCreationChoiceSection>
        <template v-if="!editor.run">
            <RunCreationChoiceSection v-model="form.status" :title="t('groups.activities.create.fields.status.label')" :options="statuses" :error="form.errors.status" />
        </template>
    </div>
</template>
