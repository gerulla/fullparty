<script setup lang="ts">
import { useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { groupProfilePictureAccept, groupImageMaxBytes, validateGroupProfilePictureFile } from '@/utils/groupProfilePictureValidation'

type ImageField = 'profile_picture' | 'background_image'
defineProps<{ name: string; photo?: string | null; cover?: string | null; canResetCover?: boolean; error?: string }>()
const emit = defineEmits<{ change: [field: ImageField, file: File]; invalid: [field: ImageField, message: string]; reset: [] }>()
const { t } = useI18n()
const prefix = 'dashboard.character_panel.customization.'
const photoInput = useTemplateRef('photoInput')
const coverInput = useTemplateRef('coverInput')

function chooseFile(field: ImageField, event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    if (!file) return
    input.value = ''
    if (!validateGroupProfilePictureFile(file).isValid || file.size > groupImageMaxBytes) {
        const reason = file.size > groupImageMaxBytes ? 'image_too_large' : 'image_invalid_format'
        emit('invalid', field, t(prefix + 'validation.' + reason))
        return
    }
    emit('change', field, file)
}
</script>

<template>
    <div>
        <div class="relative aspect-[2.35/1] overflow-hidden rounded-xl bg-elevation-4">
            <img :src="cover || '/default-homepage-bg.jpg'" alt="" class="size-full object-cover" />
            <div class="absolute end-2 top-2 flex items-center gap-1.5">
                <button v-if="cover && canResetCover" type="button" :aria-label="t(prefix + 'fields.background_image.reset')" :title="t(prefix + 'fields.background_image.reset')"
                    class="grid size-8 place-items-center rounded-full bg-black/70 text-white hover:bg-black/90" @click="emit('reset')"><UIcon name="i-lucide-rotate-ccw" /></button>
                <button type="button" class="inline-flex min-h-8 items-center gap-1.5 rounded-full bg-black/70 px-3 text-xs font-semibold text-white hover:bg-black/90" @click="coverInput?.click()">
                    <UIcon name="i-lucide-image" />{{ t('dashboard.onboarding_v2.change_cover') }}
                </button>
            </div>
        </div>
        <input ref="coverInput" type="file" name="background_image" hidden :accept="groupProfilePictureAccept" @change="chooseFile('background_image', $event)" />
        <div class="relative mx-3 -mt-7 flex items-end gap-3 sm:mx-4">
            <button type="button" class="group shrink-0 cursor-pointer rounded-full focus-visible:outline-2 focus-visible:outline-brand-400" :aria-label="t('dashboard.onboarding_v2.change_photo')" @click="photoInput?.click()">
                <span class="relative block">
                    <UAvatar :src="photo || undefined" :alt="name" class="size-[4.5rem] shadow-sm ring-4 ring-default" />
                    <span class="absolute end-0 bottom-0 grid size-6 place-items-center rounded-full bg-elevation-1 text-brand-700 shadow ring-1 ring-muted dark:bg-elevation-5 dark:text-brand-200"><UIcon name="i-lucide-camera" class="size-3.5" /></span>
                </span>
            </button>
            <div class="min-w-0 pt-8">
                <p class="truncate text-sm font-semibold text-highlighted">{{ name }}</p>
                <button type="button" class="rounded text-xs font-medium text-brand-700 hover:underline dark:text-brand-300" @click="photoInput?.click()">{{ t('dashboard.onboarding_v2.change_photo') }}</button>
            </div>
        </div>
        <input ref="photoInput" type="file" name="profile_picture" hidden :accept="groupProfilePictureAccept" @change="chooseFile('profile_picture', $event)" />
        <p v-if="error" role="alert" class="mt-3 text-sm text-error">{{ error }}</p>
    </div>
</template>
