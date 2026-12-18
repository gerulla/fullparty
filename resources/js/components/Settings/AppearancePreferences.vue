<script setup lang="ts">
import { ref, watch } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import axios from 'axios'
import { useToast } from '@nuxt/ui/composables'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { SettingsUser } from '@/Types/Settings'

const props = defineProps<{ user: SettingsUser }>()
const { t } = useI18n()
const toast = useToast()
const form = useForm({ page_transition_enabled: props.user.page_transition_enabled ?? true })
const savingTheme = ref(false)

watch(() => props.user.page_transition_enabled, enabled => {
    form.page_transition_enabled = enabled ?? true
})

function saveTransition(enabled: boolean) {
    if (form.processing) return
    form.page_transition_enabled = enabled
    form.patch(route('settings.page-transition'), {
        preserveScroll: true,
        onSuccess: () => toast.add({
            title: t('settings.toasts.title'),
            description: t('settings.appearance.saved'),
            color: 'success',
            icon: 'i-lucide-check',
        }),
        onError: () => toast.add({
            title: t('settings.toasts.error_title'),
            description: t('settings.appearance.save_failed'),
            color: 'error',
            icon: 'i-lucide-triangle-alert',
        }),
        onFinish: () => { form.page_transition_enabled = props.user.page_transition_enabled ?? true },
    })
}

async function saveTheme(enabled: boolean) {
    if (savingTheme.value) return
    const previous = props.user.seasonal_theme
    savingTheme.value = true
    router.replaceProp('auth.user.seasonal_theme', enabled)
    try {
        await axios.patch(route('settings.seasonal-theme'), { seasonal_theme: enabled })
        toast.add({
            title: t(enabled ? 'settings.appearance.enabled' : 'settings.appearance.disabled'),
            color: 'success',
            icon: 'i-lucide-check',
        })
    } catch {
        router.replaceProp('auth.user.seasonal_theme', previous)
        toast.add({
            title: t('settings.toasts.error_title'),
            description: t('settings.appearance.save_failed'),
            color: 'error',
            icon: 'i-lucide-triangle-alert',
        })
    } finally {
        savingTheme.value = false
    }
}
</script>

<template>
    <UCard class="w-full rounded-lg bg-elevation-1 dark:bg-elevation-2">
        <template #header>
            <div class="flex items-center gap-2 font-semibold">
                <UIcon name="i-lucide-sparkles" class="size-5" />
                <h3>{{ t('settings.appearance.title') }}</h3>
            </div>
        </template>
        <USwitch :model-value="form.page_transition_enabled" :disabled="form.processing || savingTheme"
            color="brand" :label="t('settings.page_transition.label')"
            :description="t('settings.page_transition.description')"
            class="w-full [--ui-brand:var(--color-brand-700)] dark:[--ui-brand:var(--color-brand-400)]"
            :ui="{ label: 'font-semibold text-highlighted', description: 'mt-1 text-sm text-muted' }"
            @update:model-value="saveTransition" />
        <USwitch :model-value="user.seasonal_theme" :disabled="form.processing || savingTheme"
            color="brand" :label="t('settings.appearance.seasonal_theme')"
            :description="t('settings.appearance.seasonal_theme_description')"
            class="mt-4 w-full border-t border-default pt-4 [--ui-brand:var(--color-brand-700)] dark:[--ui-brand:var(--color-brand-400)]"
            :ui="{ label: 'font-semibold text-highlighted', description: 'mt-1 text-sm text-muted' }"
            @update:model-value="saveTheme" />
    </UCard>
</template>
