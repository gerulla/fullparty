<script setup lang="ts" generic="T extends TransferAccount | TransferCharacter">
import { ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import { route } from 'ziggy-js'
import type { TransferAccount, TransferCharacter } from '@/Types/AdminCharacterTransfer'

const props = defineProps<{
    kind: 'characters' | 'users'
    placeholder: string
    disabled?: boolean
    excludeId?: number
}>()
const selected = defineModel<T | null>({ required: true })
const { t } = useI18n()
const query = ref('')
const items = shallowRef<T[]>([])
const loading = ref(false)
const failed = ref(false)

watch([query, () => props.excludeId], ([value], _, onCleanup) => {
    const search = value.trim()
    items.value = []
    failed.value = false
    loading.value = Boolean(search)
    if (!search) return

    const request = new AbortController()
    const timer = setTimeout(async () => {
        try {
            const { data } = await axios.get<{ data: T[] }>(route(`admin.character-transfer.${props.kind}`), {
                params: { q: search }, signal: request.signal,
            })
            if (!request.signal.aborted) items.value = data.data.filter(item => item.id !== props.excludeId)
        } catch {
            if (!request.signal.aborted) failed.value = true
        } finally {
            if (!request.signal.aborted) loading.value = false
        }
    }, 200)
    onCleanup(() => { clearTimeout(timer); request.abort() })
})

function description(item: TransferAccount | TransferCharacter) {
    return 'lodestone_id' in item ? `${item.world} · ${item.datacenter} · #${item.lodestone_id}` : `${item.email} · #${item.id}`
}
</script>

<template>
    <USelectMenu v-model="selected" v-model:search-term="query" :items="items" :loading="loading"
        :disabled="disabled" by="id" label-key="name" ignore-filter icon="i-lucide-search" class="w-full"
        :placeholder="placeholder" :search-input="{ placeholder }" :ui="{ content: 'min-w-0' }">
        <template #item="{ item }">
            <UUser :name="item.name" :description="description(item)"
                :avatar="{ src: item.avatar_url || undefined, icon: 'i-lucide-user-round' }" size="sm" />
        </template>
        <template #empty>
            {{ failed ? t('admin.character_transfer.lookup_failed') : loading ? t('general.loading') : query.trim() ? t('admin.character_transfer.no_matches') : placeholder }}
        </template>
    </USelectMenu>
</template>
