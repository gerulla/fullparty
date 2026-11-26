<script setup lang="ts">
import axios from 'axios'
import { nextTick, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { GuestCharacterSearchResult, GuestWorldOption } from '@/Types/ActivityApplications'

const props = defineProps<{
    groupSlug: string
    activityId: number
    secretKey?: string
    worlds: GuestWorldOption[]
    disabled?: boolean
}>()
const selected = defineModel<GuestCharacterSearchResult | null>({ required: true })
const { t } = useI18n()
const name = ref(selected.value?.name ?? '')
const world = ref(selected.value?.world ?? '')
const results = ref<GuestCharacterSearchResult[]>([])
const error = ref('')
const searched = ref(false)
const loading = ref(false)
const searchPanel = ref<HTMLElement | null>(null)
const selectedPanel = ref<HTMLElement | null>(null)
let request: AbortController | undefined

async function search() {
    if (props.disabled || !name.value.trim() || !world.value) return
    request?.abort()
    const controller = new AbortController()
    request = controller
    selected.value = null
    error.value = ''
    results.value = []
    loading.value = true
    searched.value = true
    try {
        const response = await axios.get(route('groups.activities.application.search-characters', {
            group: props.groupSlug, activity: props.activityId, secretKey: props.secretKey || undefined,
        }), { params: { name: name.value.trim(), world: world.value }, signal: controller.signal })
        if (!controller.signal.aborted) results.value = response.data.data
    } catch (failure) {
        if (!controller.signal.aborted) error.value = axios.isAxiosError(failure) && failure.response?.status === 422
            ? failure.response.data.message : t('groups.activities.application.form.guest_search_failed')
    } finally {
        if (!controller.signal.aborted) loading.value = false
    }
}

async function chooseCharacter(character: GuestCharacterSearchResult) {
    selected.value = character
    await nextTick()
    selectedPanel.value?.querySelector('button')?.focus({ preventScroll: true })
}

async function changeCharacter() {
    const previous = selected.value?.lodestone_id
    selected.value = null
    await nextTick()
    const previousButton = searchPanel.value?.querySelector<HTMLButtonElement>(`button[data-character="${CSS.escape(previous ?? '')}"]`)
    const focusTarget = previousButton ?? searchPanel.value?.querySelector('input')
    focusTarget?.focus({ preventScroll: true })
}

onBeforeUnmount(() => request?.abort())
</script>

<template>
    <div v-if="selected" ref="selectedPanel" class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-elevated p-3">
        <UUser :name="selected.name" :description="[selected.world, selected.datacenter].filter(Boolean).join(' · ')"
            :avatar="{ src: selected.avatar_url ?? undefined, icon: 'i-lucide-user-round' }" />
        <UButton v-if="!disabled" type="button" color="neutral" variant="ghost" icon="i-lucide-arrow-left-right"
            class="rounded-lg" :label="t('groups.activities.overview.self_signup.guest.change')" @click="changeCharacter" />
    </div>
    <section v-else ref="searchPanel" class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
            <UFormField :label="t('groups.activities.application.form.guest_name_field')">
                <UInput v-model="name" class="w-full" size="lg" :maxlength="255" :disabled="disabled"
                    :placeholder="t('groups.activities.application.form.guest_name_placeholder')" @keydown.enter.prevent="search" />
            </UFormField>
            <UFormField :label="t('groups.activities.application.form.guest_world_field')">
                <USelectMenu v-model="world" :items="worlds" value-key="value" class="w-full" size="lg" :disabled="disabled"
                    :placeholder="t('groups.activities.application.form.guest_world_placeholder')" />
            </UFormField>
            <UButton type="button" icon="i-lucide-search" size="lg" color="neutral" variant="soft" class="justify-center rounded-lg"
                :label="t('groups.activities.application.form.guest_search_button')" :loading="loading"
                :disabled="disabled || !name.trim() || !world" @click="search" />
        </div>
        <p class="text-sm text-muted">{{ t('groups.activities.overview.self_signup.guest.search_hint') }}</p>
        <UAlert v-if="error" color="warning" variant="soft" icon="i-lucide-circle-alert"
            :title="t('groups.activities.application.form.guest_search_error_title')" :description="error" />
        <div v-else-if="results.length" class="grid gap-2" :aria-label="t('groups.activities.application.form.guest_results_title')">
            <button v-for="result in results" :key="result.lodestone_id" type="button" :disabled="disabled"
                class="flex items-center rounded-lg p-3 text-left ring-1 ring-inset ring-default hover:bg-elevated"
                :data-character="result.lodestone_id" @click="chooseCharacter(result)">
                <UUser :name="result.name" :description="[result.world, result.datacenter].filter(Boolean).join(' · ')"
                    :avatar="{ src: result.avatar_url ?? undefined, icon: 'i-lucide-user-round' }" />
            </button>
        </div>
        <p v-else-if="searched && !loading" role="status" class="text-sm text-muted">{{ t('groups.activities.application.form.guest_no_results_title') }}</p>
    </section>
</template>
