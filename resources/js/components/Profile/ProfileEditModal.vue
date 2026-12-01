<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue'
import { useObjectUrl } from '@vueuse/core'
import { useForm } from '@inertiajs/vue3'
import { useToast } from '@nuxt/ui/composables'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { DashboardHomeProfileOptions, DashboardProfile } from '@/Types/Dashboard'
import ProfileImageFields from '@/components/Profile/ProfileImageFields.vue'
import { sanitizeMultilineText, sanitizeMultilineTextForInput } from '@/utils/textInputSanitizer'

const props = defineProps<{ profile: DashboardProfile; homeProfileOptions: DashboardHomeProfileOptions }>()
const { t } = useI18n()
const toast = useToast()
const isOpen = ref(false)
const focusBio = ref(false)
const bioInput = useTemplateRef('bioInput')
const defaultJob = '__default__'
const prefix = 'dashboard.character_panel.customization.'
const form = useForm({
    display_character_class_id: defaultJob,
    description: '',
    profile_picture: null as File | null,
    background_image: null as File | null,
    reset_background_image: false,
})
const photoPreview = useObjectUrl(() => form.profile_picture ?? undefined)
const coverPreview = useObjectUrl(() => form.background_image ?? undefined)
const customCover = computed(() => coverPreview.value || (!form.reset_background_image && props.profile.home_profile.background_image_url))
const jobs = computed(() => [
    { label: t(prefix + 'display_job_default'), value: defaultJob },
    ...props.homeProfileOptions.character_classes.map(job => ({ label: job.name, value: String(job.id) })),
])
const bio = computed({
    get: () => form.description,
    set: (value: string) => {
        form.description = sanitizeMultilineTextForInput(value)
        form.clearErrors('description')
    },
})

function open(field?: 'bio') {
    form.reset()
    form.clearErrors()
    form.display_character_class_id = props.profile.home_profile.display_character_class_id?.toString() ?? defaultJob
    form.description = props.profile.home_profile.description ?? ''
    focusBio.value = field === 'bio'
    isOpen.value = true
}

function chooseFile(field: 'profile_picture' | 'background_image', file: File) {
    form.clearErrors(field)
    form[field] = file
    if (field === 'background_image') form.reset_background_image = false
}

function resetCover() {
    form.background_image = null
    form.reset_background_image = true
    form.clearErrors('background_image')
}

function save() {
    form.transform(data => ({
        ...data,
        display_character_class_id: data.display_character_class_id === defaultJob ? null : data.display_character_class_id,
        description: sanitizeMultilineText(data.description),
        reset_background_image: data.reset_background_image ? '1' : '0',
        _method: 'put',
    })).post(route('profile.update', { user: props.profile.id }), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            isOpen.value = false
            toast.add({ title: t(prefix + 'updated'), icon: 'i-lucide-check', color: 'success' })
        },
    })
}

defineExpose({ open })
</script>

<template>
    <UModal v-model:open="isOpen" :title="t('profile.edit')" :description="t('profile.edit_hint')"
        :ui="{ content: 'rounded-2xl', header: 'border-0', footer: 'justify-end' }"
        @after:enter="focusBio && bioInput?.textareaRef?.focus()" @after:leave="!isOpen && form.reset()">
        <template #body>
            <form id="edit-owner-profile" class="space-y-4" @submit.prevent="save">
                <ProfileImageFields :name="profile.primary_character?.name || profile.name" :photo="photoPreview || profile.avatar_url || profile.primary_character?.avatar_url"
                    :cover="customCover || null" can-reset-cover :error="form.errors.profile_picture || form.errors.background_image"
                    @change="chooseFile" @invalid="(field, message) => form.setError(field, message)" @reset="resetCover" />
                <UFormField :label="t(prefix + 'fields.display_job.label')" :error="form.errors.display_character_class_id">
                    <USelect v-model="form.display_character_class_id" :items="jobs" class="w-full" />
                </UFormField>
                <UFormField :label="t(prefix + 'fields.description.label')" :error="form.errors.description" :hint="form.description.length + '/255'">
                    <UTextarea ref="bioInput" v-model="bio" :rows="3" :maxlength="255" :placeholder="t(prefix + 'fields.description.placeholder')" class="w-full" />
                </UFormField>
            </form>
        </template>
        <template #footer>
            <UButton color="neutral" variant="ghost" :label="t('general.cancel')" @click="isOpen = false" />
            <UButton type="submit" form="edit-owner-profile" color="brand" :label="t('general.save')" :loading="form.processing"
                :disabled="Boolean(form.errors.profile_picture || form.errors.background_image)" />
        </template>
    </UModal>
</template>
