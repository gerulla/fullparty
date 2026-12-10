<script setup lang="ts">
import { ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { route } from 'ziggy-js'
import type { IntegrationChoice, IntegrationPrompt } from '@/Types/GroupIntegration'

const props = defineProps<{ group: { name: string; slug: string }; initial?: IntegrationChoice[] }>()
const { t } = useI18n()
const page = usePage()
const choices = ref<IntegrationChoice[]>(props.initial ?? [])
const loading = ref(false)
const failed = ref(false)
const saving = ref<number | null>(null)

async function load() {
    loading.value = true
    failed.value = false
    try {
        const { data } = await axios.get(route('groups.dashboard.sharing', { group: props.group.slug }))
        choices.value = data.choices
    } catch { failed.value = true }
    finally { loading.value = false }
}
watch(() => [props.group.slug, props.initial] as const, ([, initial]) => {
    if (initial) choices.value = initial
    else void load()
}, { immediate: true })
watch(() => page.props.integrationConsent as IntegrationPrompt | null, (next, previous) => {
    if (previous?.group.slug === props.group.slug && previous.id !== next?.id && saving.value === null) void load()
})

async function change(choice: IntegrationChoice) {
    if (saving.value !== null) return
    saving.value = choice.id
    failed.value = false
    try {
        const granted = !choice.granted
        const { data } = await axios.put(route('groups.dashboard.sharing.update', { group: props.group.slug, integration: choice.id }), { granted })
        choices.value = choices.value.map(row => row.id === choice.id ? { ...row, granted } : row)
        router.replaceProp('integrationConsent', data.next)
    } catch { failed.value = true }
    finally { saving.value = null }
}
</script>

<template>
    <div class="space-y-4 rounded-2xl bg-elevation-1 p-5 dark:bg-elevation-3">
        <p class="text-sm/6 text-default">{{ t('group_api_consent.settings_help', { group: group.name }) }}</p>
        <UAlert v-if="failed" color="error" :description="t('group_api_consent.retry')" :actions="[{ label: t('general.try_again'), onClick: load }]" />
        <USkeleton v-if="loading" class="h-20 w-full rounded-xl" />
        <p v-else-if="!choices.length && !failed" class="text-sm/6 text-muted">{{ t('group_api_consent.none') }}</p>
        <ul v-else class="divide-y divide-default">
            <li v-for="choice in choices" :key="choice.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                <div><p class="font-semibold text-highlighted">{{ choice.name }}</p>
                    <p class="text-sm text-muted">{{ t(choice.granted ? 'group_api_consent.allowed' : 'group_api_consent.private') }}</p></div>
                <UButton v-if="choice.granted || choice.can_share" variant="outline" color="neutral" :disabled="saving !== null"
                    :loading="saving === choice.id" :label="t(choice.granted ? 'group_api_consent.withdraw' : 'group_api_consent.share')" @click="change(choice)" />
            </li>
        </ul>
        <p class="text-sm/6 text-muted">{{ t('group_api_consent.control') }}</p>
    </div>
</template>
