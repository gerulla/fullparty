<script setup lang="ts">
import axios from 'axios'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { EventGroup } from '@/Types/SiteEvent'

const props = defineProps<{ initial: EventGroup[] }>()
const ids = defineModel<number[]>({ required: true })
const { t } = useI18n()
const search = ref('')
const results = ref<EventGroup[]>([])
const chosen = ref<EventGroup[]>([])
const loading = ref(false)
const failed = ref(false)
const items = computed(() => {
    const groups = new Map([...props.initial, ...chosen.value, ...results.value].map(group => [group.id, group]))
    return [...groups.values()].filter(group => ids.value.includes(group.id) || results.value.includes(group))
        .map(group => ({ id: group.id, label: group.name + ' (/' + group.slug + ')' }))
})

watch(search, (value, _, onCleanup) => {
    const q = value.trim()
    results.value = []
    failed.value = false
    loading.value = q.length >= 2
    if (!loading.value) return
    const controller = new AbortController()
    const timer = setTimeout(async () => {
        try {
            const response = await axios.get<EventGroup[]>(route('admin.events.groups'), {
                params: { q }, signal: controller.signal,
            })
            if (!controller.signal.aborted) results.value = response.data
        } catch {
            if (!controller.signal.aborted) failed.value = true
        } finally {
            if (!controller.signal.aborted) loading.value = false
        }
    }, 250)
    onCleanup(() => { clearTimeout(timer); controller.abort() })
})

function select(selection: number[]) {
    const available = [...chosen.value, ...results.value]
    chosen.value = available.filter((group, i) => selection.includes(group.id) && available.findIndex(g => g.id === group.id) === i)
    ids.value = selection
}
</script>

<template>
    <UFormField :label="t('site_events.groups')" :error="failed && t('site_events.search_failed')">
        <USelectMenu v-model:search-term="search" :model-value="ids" :items="items" :loading="loading"
            multiple ignore-filter value-key="id" class="w-full" :placeholder="t('site_events.search_groups')"
            @update:model-value="select">
            <template #empty>{{ t(search.trim().length < 2 ? 'site_events.search_groups' : 'site_events.no_groups') }}</template>
        </USelectMenu>
    </UFormField>
</template>
