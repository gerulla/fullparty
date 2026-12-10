<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { route } from 'ziggy-js'
import type { IntegrationPrompt } from '@/Types/GroupIntegration'

const page = usePage()
const { t } = useI18n()
const pending = computed(() => page.props.integrationConsent as IntegrationPrompt | null)
const busy = ref(false)
const failed = ref(false)
watch(() => pending.value?.id, () => { failed.value = false })

async function decide(granted: boolean) {
    const prompt = pending.value
    if (!prompt || busy.value) return
    busy.value = true
    failed.value = false
    try {
        const { data } = await axios.put(route('groups.dashboard.sharing.update', { group: prompt.group.slug, integration: prompt.id }), { granted })
        router.replaceProp('integrationConsent', data.next)
    } catch (error) {
        failed.value = true
        if (axios.isAxiosError(error) && [403, 404, 409].includes(error.response?.status ?? 0)) {
            router.reload({ only: ['integrationConsent'] })
        }
    } finally { busy.value = false }
}
</script>

<template>
    <UModal v-if="pending" :key="pending.id" :open="true" :dismissible="false" :close="false"
        :title="t('group_api_consent.prompt', { name: pending.name })"
        :description="t('group_api_consent.purpose', { group: pending.group.name })"
        :ui="{ content: 'rounded-2xl bg-elevation-1 dark:bg-elevation-3 dark:[--ui-primary:var(--color-brand-400)]', title: 'text-xl font-semibold text-highlighted', footer: 'flex-wrap justify-end gap-3' }">
        <template #body>
            <div class="space-y-4">
                <div class="flex items-start gap-3 rounded-xl bg-elevated p-4">
                    <UIcon name="ic:baseline-discord" class="mt-0.5 size-6 shrink-0 text-brand-700 dark:text-brand-300" />
                    <p class="text-sm/6 text-highlighted">{{ t('group_api_consent.fields') }}</p>
                </div>
                <p class="text-sm/6 text-muted">{{ t('group_api_consent.control') }}</p>
                <UButton :href="route('legal.privacy')" target="_blank" rel="noopener noreferrer" color="neutral" variant="link"
                    class="px-0" trailing-icon="i-lucide-arrow-up-right" :label="t('group_api_consent.privacy')" />
                <UAlert v-if="failed" color="error" :description="t('group_api_consent.retry')" />
            </div>
        </template>
        <template #footer>
            <UButton variant="outline" color="neutral" :disabled="busy" :label="t('group_api_consent.decline')" @click="decide(false)" />
            <UButton color="primary" :loading="busy" :label="t('group_api_consent.share')" @click="decide(true)" />
        </template>
    </UModal>
</template>
