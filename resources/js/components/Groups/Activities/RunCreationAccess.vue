<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RunCreationChoiceSection from './RunCreationChoiceSection.vue'
import type { RunCreationEditor } from '@/composables/useRunCreation'

const props = defineProps<{ editor: RunCreationEditor }>()
const { form } = props.editor
const { t } = useI18n()
const copy = (key: string) => t(`groups.activities.create.choices.${key}`)
const audience = computed({
    get: () => form.is_public ? 'public' : 'members',
    set: value => props.editor.setPublic(value === 'public'),
})
const joinMethod = computed({
    get: () => form.needs_application ? 'apply' : 'choose',
    set: value => { form.needs_application = value === 'apply' },
})
const audiences = computed(() => [
    { value: 'public', label: copy('everyone'), description: copy('everyone_help'), icon: 'i-lucide-globe' },
    { value: 'members', label: t('groups.activities.create.fields.visibility.members_only'), description: copy('members_help'), icon: 'i-lucide-users-round' },
])
const methods = computed(() => [
    { value: 'apply', label: copy('apply'), description: copy('apply_help'), icon: 'i-lucide-file-check-2' },
    { value: 'choose', label: copy('choose'), description: copy('choose_help'), icon: 'i-lucide-layout-grid' },
])
const statuses = computed(() => [
    { value: 'draft', label: t('groups.activities.statuses.draft'), description: copy('draft_help'), icon: 'i-lucide-pencil-line' },
    { value: 'scheduled', label: t('groups.activities.statuses.scheduled'), description: copy('scheduled_help'), icon: 'i-lucide-calendar-check' },
])
</script>

<template>
    <div class="space-y-4">
        <RunCreationChoiceSection v-model="audience" :title="copy('audience')" :options="audiences" :error="form.errors.is_public">
            <div v-if="form.is_public" class="relative mt-3 flex items-center gap-3 rounded-xl border border-default px-4 py-3.5">
                <UIcon name="i-lucide-user-round-plus" class="size-6 shrink-0 text-muted" aria-hidden="true" />
                <USwitch v-model="form.allow_guest_applications" :label="copy('guests')"
                    :description="t('groups.activities.create.fields.allow_guest_applications.help')"
                    class="min-w-0 flex-1 flex-row-reverse items-center gap-3"
                    :ui="{ wrapper: 'ms-0 flex-1', label: 'cursor-pointer font-semibold after:absolute after:inset-0', container: 'relative z-10 shrink-0' }" />
            </div>
            <p v-if="form.is_public && form.errors.allow_guest_applications" role="alert" class="mt-2 text-sm text-error">{{ form.errors.allow_guest_applications }}</p>
        </RunCreationChoiceSection>
        <template v-if="!editor.run">
            <RunCreationChoiceSection v-model="joinMethod" :title="copy('method')" :options="methods" :error="form.errors.needs_application" />
            <RunCreationChoiceSection v-model="form.status" :title="t('groups.activities.create.fields.status.label')" :options="statuses" :error="form.errors.status" />
        </template>
    </div>
</template>
