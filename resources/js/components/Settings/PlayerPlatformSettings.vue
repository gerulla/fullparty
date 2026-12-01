<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import { useToast } from '@nuxt/ui/composables'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { SettingsUser } from '@/Types/Settings'
import GamePlatformPicker from './GamePlatformPicker.vue'

const props = defineProps<{ user: SettingsUser }>()
const { t } = useI18n()
const toast = useToast()
const form = useForm({ platforms: [...(props.user.platforms ?? [])] })
function save() {
    form.put(route('settings.platforms'), {
        preserveScroll: true,
        onSuccess: () => {
            toast.add({ title: t('settings.toasts.platforms_saved'), color: 'success', icon: 'i-lucide-circle-check' })
        },
    })
}
</script>

<template>
    <form id="platforms" class="scroll-mt-32" @submit.prevent="save">
        <UCard class="rounded-lg bg-elevation-1 dark:bg-elevation-2">
            <template #header>
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <h3 class="flex items-center gap-2 font-semibold"><UIcon name="i-lucide-gamepad-2" class="size-5" />{{ t('dashboard.onboarding_v2.platforms.title') }}</h3>
                        <p class="mt-1 text-sm text-muted">{{ t('dashboard.onboarding_v2.platforms.hint') }}</p>
                    </div>
                    <UButton type="submit" color="neutral" class="shrink-0" :label="t('general.save')" :loading="form.processing" :disabled="!form.isDirty || !form.platforms.length" />
                </div>
            </template>
            <div class="@container">
                <GamePlatformPicker v-model="form.platforms" class="@min-[30rem]:grid-cols-3 @min-[54rem]:grid-cols-6" />
            </div>
            <p v-if="form.hasErrors" role="alert" class="mt-3 text-sm text-error">{{ Object.values(form.errors)[0] }}</p>
        </UCard>
    </form>
</template>
