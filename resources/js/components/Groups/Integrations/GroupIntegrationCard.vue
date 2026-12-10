<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useClipboard } from '@vueuse/core'
import axios from 'axios'
import { route } from 'ziggy-js'
import { useI18n } from 'vue-i18n'
import { useConfirmationModal } from '@/composables/useConfirmationModal'
import type { GroupIntegration, IntegrationKey, IntegrationMode, IntegrationScope, SandboxActivityOption } from '@/Types/GroupIntegration'
import IntegrationScopePicker from './IntegrationScopePicker.vue'
import IntegrationSandboxPanel from './IntegrationSandboxPanel.vue'

const props = defineProps<{ groupSlug: string; integration: GroupIntegration; activities: SandboxActivityOption[]; states: Record<string, string> }>()
const emit = defineEmits<{ changed: [result?: IntegrationKey] }>()
const { t } = useI18n()
const l = (key: string) => t('group_api_settings.' + key)
const confirmation = useConfirmationModal()
const { copy, copied } = useClipboard({ legacy: true })
const scopes = ref<IntegrationScope[]>([...props.integration.scopes])
const editing = ref(false)
const expanded = ref(false)
const error = ref('')
const busy = ref(false)
const environments: IntegrationMode[] = ['development', 'production']
const modes = computed(() => environments.filter(env => env === 'development' || props.integration.mode === 'production' || props.integration.production_key))
watch(() => props.integration, integration => { if (!editing.value) scopes.value = [...integration.scopes] })
function endpoint(name: string, extra: Record<string, string | number> = {}) {
    return route('groups.dashboard.integrations.' + name, { group: props.groupSlug, integration: props.integration.id, ...extra })
}
async function mutate(method: 'put' | 'post' | 'delete', url: string, payload?: object) {
    if (busy.value) return
    busy.value = true
    error.value = ''
    try {
        const { data } = await axios.request({ method, url, data: payload })
        if (method === 'put') editing.value = false
        emit('changed', data.key ? data : undefined)
    } catch (e) {
        error.value = axios.isAxiosError(e) ? (e.response?.data?.message ?? l('fetch_error')) : l('fetch_error')
    } finally { busy.value = false }
}
async function configure(mode: IntegrationMode) {
    const nextScopes = editing.value ? scopes.value : props.integration.scopes
    const requestsConsent = mode === 'production' && nextScopes.includes('discord:read') &&
        (props.integration.mode !== 'production' || !props.integration.scopes.includes('discord:read'))
    if (requestsConsent || mode !== props.integration.mode) {
        const title = mode !== props.integration.mode ? l('switch_' + mode) : l('permissions')
        const confirmed = await confirmation.open({ title, description: props.integration.name,
            warningText: l(requestsConsent ? 'production_warning' : mode + '_help'), severity: 'warning', confirmLabel: title })
        if (!confirmed) return
    }
    await mutate('put', endpoint('update'), { mode, scopes: nextScopes, confirm_member_prompt: requestsConsent })
}
async function manageKey(env: IntegrationMode, revoke: boolean) {
    const exists = props.integration[env === 'development' ? 'development_key' : 'production_key']
    const title = l(revoke ? 'revoke' : exists ? 'rotate' : 'issue')
    if (exists && !await confirmation.open({ title, description: props.integration.name + ' · ' + l(env + '_key'),
        warningText: l('invalidates'), severity: 'warning', confirmLabel: title })) return
    await mutate(revoke ? 'delete' : 'post', endpoint('key', { environment: env }))
}
async function removeMock(id: number) {
    if (await confirmation.open({ title: l('remove_mock'), description: props.integration.name, warningText: l('remove_mock_help'),
        confirmLabel: l('remove_mock'), severity: 'warning' })) await mutate('delete', endpoint('mock.destroy', { mock: id }))
}
async function deleteIntegration() {
    const confirmed = await confirmation.open({
        title: l('delete_integration'),
        description: props.integration.name,
        warningText: l('delete_warning'),
        confirmLabel: l('delete_integration'),
        confirmIcon: 'i-lucide-trash-2',
        severity: 'error',
    })
    if (confirmed) await mutate('delete', endpoint('destroy'))
}
</script>

<template>
    <article class="@container/integration overflow-hidden rounded-2xl border border-default bg-elevation-1 dark:bg-elevation-3">
        <button type="button" class="flex min-h-16 w-full items-center gap-3 px-4 py-3 text-start hover:bg-elevated/50 focus-visible:outline-primary focus-visible:-outline-offset-2 sm:px-5"
            :aria-expanded="expanded" @click="expanded = !expanded">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-brand-100 text-brand-700 dark:bg-brand-400/15 dark:text-brand-300">
                <UIcon name="i-lucide-blocks" class="size-5" />
            </span>
            <strong class="min-w-0 flex-1 wrap-anywhere">{{ integration.name }}</strong>
            <UBadge color="neutral" variant="subtle" class="rounded-full">{{ l(integration.mode) }}</UBadge>
            <UIcon name="i-lucide-chevron-down" class="size-4 shrink-0 text-muted transition-transform" :class="{ 'rotate-180': expanded }" />
        </button>
        <div v-if="expanded" class="border-t border-default bg-elevation-2/50 p-3 dark:bg-elevation-1/60 sm:p-5">
            <UAlert v-if="error" role="alert" color="error" class="mb-4" :description="error" />
            <div class="grid items-start gap-5 @min-[54rem]/integration:grid-cols-[minmax(0,1.9fr)_minmax(18rem,1fr)]">
                <IntegrationSandboxPanel :runs="integration.mock_runs" :activities="activities" :states="states" :busy="busy"
                    @add="(template, status) => mutate('post', endpoint('mock.store'), { template, status })" @remove="removeMock" />
                <aside class="min-w-0 divide-y divide-default rounded-xl border border-default bg-elevation-1 px-4 dark:bg-elevation-3">
                    <div class="space-y-3 py-4">
                        <h3 class="flex items-center gap-2 font-semibold text-highlighted">
                            <UIcon name="i-lucide-settings-2" class="size-4 text-muted" />{{ l('settings') }}
                        </h3>
                        <div>
                            <p class="mb-1 text-xs font-medium text-muted">{{ l('integration_id') }}</p>
                            <div class="flex items-center justify-between gap-2 rounded-lg bg-elevated/70 px-2.5 py-1">
                                <code class="min-w-0 select-all break-all text-xs leading-5">{{ integration.public_id }}</code>
                                <UButton color="neutral" variant="ghost" size="sm" class="shrink-0" :icon="copied ? 'i-lucide-check' : 'i-lucide-copy'"
                                    :aria-label="l(copied ? 'copied' : 'copy_id')" :title="l(copied ? 'copied' : 'copy_id')" @click="copy(integration.public_id)" />
                            </div>
                        </div>
                    </div>
                    <section class="space-y-2 py-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h4 class="text-sm font-semibold text-highlighted">{{ l('environment') }}</h4>
                            <UBadge color="neutral" variant="soft" :icon="integration.mode === 'development' ? 'i-lucide-code-xml' : 'i-lucide-database'">{{ l(integration.mode) }}</UBadge>
                        </div>
                        <p class="text-sm leading-5 text-muted">{{ l(integration.mode + '_help') }}</p>
                        <UButton variant="outline" color="neutral" size="sm" icon="i-lucide-arrow-left-right" :disabled="busy || editing"
                            :label="l(integration.mode === 'development' ? 'switch_production' : 'switch_development')"
                            @click="configure(integration.mode === 'development' ? 'production' : 'development')" />
                    </section>
                    <section v-for="env in modes" :key="env" class="space-y-2 py-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h4 class="text-sm font-semibold text-highlighted">{{ l(env + '_key') }}</h4>
                            <span class="flex items-center gap-1.5 text-xs text-muted">
                                <span class="size-1.5 rounded-full" :class="integration[env === 'development' ? 'development_key' : 'production_key'] ? 'bg-success' : 'bg-muted'" />
                                {{ l(integration[env === 'development' ? 'development_key' : 'production_key'] ? 'issued' : 'no_key') }}
                            </span>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <UButton v-if="env === 'development' || integration.mode === 'production'" color="neutral" variant="outline" size="sm" :disabled="busy"
                                :label="l(integration[env === 'development' ? 'development_key' : 'production_key'] ? 'rotate' : 'issue')" @click="manageKey(env, false)" />
                            <UButton v-if="integration[env === 'development' ? 'development_key' : 'production_key']" color="error" variant="ghost" size="sm"
                                :disabled="busy" :label="l('revoke')" @click="manageKey(env, true)" />
                        </div>
                    </section>
                    <section class="space-y-3 py-4">
                        <template v-if="editing">
                            <IntegrationScopePicker v-model="scopes" />
                            <div class="flex justify-end gap-2">
                                <UButton variant="ghost" color="neutral" :disabled="busy" :label="t('general.cancel')" @click="editing = false" />
                                <UButton :loading="busy" :disabled="!scopes.length" :label="t('general.save')" @click="configure(integration.mode)" />
                            </div>
                        </template>
                        <template v-else>
                            <div class="flex items-center justify-between gap-2">
                                <h4 class="text-sm font-semibold text-highlighted">{{ l('permissions') }}</h4>
                                <UButton icon="i-lucide-pencil" color="neutral" variant="ghost" size="sm" :disabled="busy" :label="t('general.edit')"
                                    @click="scopes = [...integration.scopes]; editing = true" />
                            </div>
                            <ul class="flex flex-wrap gap-1.5">
                                <li v-for="scope in integration.scopes" :key="scope">
                                    <UBadge variant="soft" color="neutral" class="rounded-md">{{ l('scopes.' + scope.split(':')[0]) }}</UBadge>
                                </li>
                            </ul>
                        </template>
                    </section>
                    <div class="py-3">
                        <UButton color="error" variant="ghost" icon="i-lucide-trash-2" size="sm" :disabled="busy" :label="l('delete_integration')" @click="deleteIntegration" />
                    </div>
                </aside>
            </div>
        </div>
    </article>
</template>
