<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { route } from 'ziggy-js'
import type { GroupIntegrationSettings, IntegrationKey, IntegrationScope } from '@/Types/GroupIntegration'
import IntegrationScopePicker from './IntegrationScopePicker.vue'
import GroupIntegrationCard from './GroupIntegrationCard.vue'

const props = defineProps<{ group: { slug: string } }>()
const { t } = useI18n()
const data = ref<GroupIntegrationSettings>()
const error = ref('')
const loading = ref(false)
const creating = ref(false)
const saving = ref(false)
const name = ref('')
const scopes = ref<IntegrationScope[]>(['group:read', 'runs:read'])
const issued = ref<IntegrationKey | null>(null)
const copied = ref(false)
const credentialInput = ref<HTMLInputElement | null>(null)
async function load() {
    loading.value = true
    try {
        const response = await axios.get(route('groups.dashboard.integrations.index', { group: props.group.slug }))
        data.value = response.data
        error.value = ''
    } catch { error.value = t('group_api_settings.fetch_error') }
    finally { loading.value = false }
}
onMounted(load)
function create() {
    name.value = ''
    scopes.value = ['group:read', 'runs:read']
    error.value = ''
    creating.value = true
}
function changed(result?: IntegrationKey) {
    if (result?.key) { issued.value = result; copied.value = false }
    void load()
}
async function submit() {
    if (!name.value.trim() || !scopes.value.length || saving.value) return
    saving.value = true
    try {
        const { data: result } = await axios.post(route('groups.dashboard.integrations.store', { group: props.group.slug }), { name: name.value.trim(), scopes: scopes.value })
        creating.value = false
        changed(result)
    } catch (e) { error.value = axios.isAxiosError(e) ? (e.response?.data?.message ?? t('group_api_settings.fetch_error')) : t('group_api_settings.fetch_error') }
    finally { saving.value = false }
}
async function copy() {
    if (!issued.value?.key) return
    try { await navigator.clipboard.writeText(issued.value.key); copied.value = true }
    catch { credentialInput.value?.focus(); credentialInput.value?.select() }
}
</script>

<template>
    <div class="space-y-4 dark:[--ui-primary:var(--color-brand-400)]">
        <div class="flex flex-wrap items-start justify-between gap-4 rounded-2xl bg-elevation-1 p-5 dark:bg-elevation-3">
            <div class="max-w-prose space-y-2">
                <p class="text-sm/6">{{ t('group_api_settings.intro') }}</p>
                <UButton v-if="data" :href="data.docs_url" target="_blank" rel="noopener noreferrer" color="neutral" variant="link"
                    class="px-0" trailing-icon="i-lucide-arrow-up-right" :label="t('group_api_settings.documentation')" />
            </div>
            <UButton color="primary" icon="i-lucide-plus" :label="t('group_api_settings.new')" @click="create" />
        </div>
        <UAlert v-if="error && !creating" color="error" :description="error" :actions="[{ label: t('general.try_again'), onClick: load }]" />
        <USkeleton v-if="loading && !data" class="h-28 w-full rounded-2xl" />
        <template v-if="data">
            <p v-if="!data.integrations.length" class="px-2 text-sm text-muted">{{ t('group_api_settings.empty') }}</p>
            <GroupIntegrationCard v-for="integration in data.integrations" :key="integration.id" :integration="integration"
                :group-slug="group.slug" :activities="data.activities" :states="data.states" @changed="changed" />
        </template>

        <UModal v-model:open="creating" :title="t('group_api_settings.new')" :description="t('group_api_settings.new_help')"
            :dismissible="!saving" :close="!saving" :ui="{ content: 'rounded-2xl dark:[--ui-primary:var(--color-brand-400)]', footer: 'justify-end' }">
            <template #body>
                <form id="new-group-integration" class="space-y-5" @submit.prevent="submit">
                    <UFormField :label="t('group_api_settings.name')" required>
                        <UInput v-model="name" class="w-full" maxlength="100" required autofocus />
                    </UFormField>
                    <IntegrationScopePicker v-model="scopes" />
                    <UAlert v-if="error" color="error" :description="error" />
                </form>
            </template>
            <template #footer>
                <UButton color="neutral" variant="ghost" :disabled="saving" :label="t('general.cancel')" @click="creating = false" />
                <UButton form="new-group-integration" type="submit" :loading="saving" :disabled="!name.trim() || !scopes.length" :label="t('group_api_settings.create')" />
            </template>
        </UModal>

        <UModal :open="Boolean(issued?.key)" :title="t('group_api_settings.' + (issued?.environment ?? 'development') + '_key')"
            :description="t('group_api_settings.key_once')" :dismissible="false" :close="false" :ui="{ content: 'rounded-2xl dark:[--ui-primary:var(--color-brand-400)]', footer: 'justify-end' }">
            <template #body>
                <label class="sr-only" for="issued-api-key">{{ t('group_api_settings.credential') }}</label>
                <input id="issued-api-key" ref="credentialInput" readonly :value="issued?.key" spellcheck="false"
                    class="w-full rounded-lg border border-default bg-elevated p-3 font-mono text-sm" @focus="credentialInput?.select()" />
            </template>
            <template #footer>
                <UButton variant="outline" color="neutral" :icon="copied ? 'i-lucide-check' : 'i-lucide-copy'"
                    :label="t(copied ? 'group_api_settings.copied' : 'group_api_settings.copy')" @click="copy" />
                <UButton :label="t('general.close')" @click="issued = null" />
            </template>
        </UModal>
    </div>
</template>
