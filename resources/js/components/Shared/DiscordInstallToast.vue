<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { useToast } from '@nuxt/ui/composables'
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'

const page = usePage<{ flash?: { success?: string[] } }>()
const toast = useToast()
const { t } = useI18n()

// The personal Discord callback always returns through a full page load.
onMounted(() => {
    const success = page.props.flash?.success
    if (Array.isArray(success) && success.includes('discord_app_user_installed')) {
        toast.add({ title: t('settings.discord_integration.feedback.discord_app_user_installed'), color: 'success', icon: 'i-lucide-circle-check' })
    }
})
</script>

<template></template>
