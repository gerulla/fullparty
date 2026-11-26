<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const page = usePage<{ flash?: { success?: string[]; data?: { discord_install_cancelled?: boolean } } }>()
const { t } = useI18n()
const feedback = computed(() => {
    const error = page.props.errors?.error
    if (typeof error === 'string' && ['discord_app_oauth_invalid_state', 'discord_app_oauth_failed', 'discord_app_already_linked'].includes(error)) {
        return { key: error, color: 'error' as const, icon: 'i-lucide-circle-alert' }
    }
    if (page.props.flash?.data?.discord_install_cancelled) {
        return { key: 'cancelled', color: 'info' as const, icon: 'i-lucide-info' }
    }
    const success = page.props.flash?.success
    const installed = Array.isArray(success) && success.find(key => key === 'discord_app_user_installed' || key === 'discord_app_guild_installed')
    return installed ? { key: installed, color: 'success' as const, icon: 'i-lucide-circle-check' } : null
})
</script>

<template>
    <UAlert v-if="feedback" :color="feedback.color" variant="soft" :icon="feedback.icon"
        :role="feedback.color === 'error' ? 'alert' : 'status'" class="rounded-lg"
        :title="t(`settings.discord_integration.feedback.${feedback.key}`)" />
</template>
