<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { PartyFinderCharacter, PartyFinderCharacterOption } from '@/Types/ActivityManagement'

const props = defineProps<{ groupSlug: string; activityId: number; disabled: boolean }>()
const selected = defineModel<PartyFinderCharacter | null>({ required: true })
const { t } = useI18n()
const search = ref('')
const characters = ref<PartyFinderCharacterOption[]>([])
const pending = ref(false)
const failed = ref(false)
const hasMore = ref(false)
let nextPage = 1
let controller: AbortController | undefined
let timer: ReturnType<typeof setTimeout> | undefined

const key = (name: string, world: string) => name + '@' + world
const items = computed(() => (['own', 'admins', 'moderators', 'members'] as const).flatMap(group => {
    const options = characters.value.filter(character => character.group === group).map(character => ({
        type: 'item' as const, label: character.name, description: character.world, value: key(character.name, character.world),
        avatar: { src: character.avatar_url || undefined, alt: character.name },
    }))
    return options.length ? [[{ type: 'label' as const, label: t('party_finder.picker.' + group) }, ...options]] : []
}))

function choose(character: PartyFinderCharacterOption) {
    selected.value = { character_name: character.name, world: character.world, avatar_url: character.avatar_url }
}
function select(value: string) {
    const character = characters.value.find(row => key(row.name, row.world) === value)
    if (character) choose(character)
}

async function load() {
    controller?.abort()
    const request = new AbortController()
    controller = request
    pending.value = true
    failed.value = false
    try {
        const { data } = await axios.get<{ characters: PartyFinderCharacterOption[]; has_more: boolean }>(
            route('groups.dashboard.activities.party-finder-info.characters', { group: props.groupSlug, activity: props.activityId }),
            { params: { search: search.value.trim(), page: nextPage }, signal: request.signal },
        )
        if (request.signal.aborted) return
        characters.value.push(...data.characters)
        if (nextPage === 1 && !search.value.trim() && !selected.value && data.characters[0]?.group === 'own') {
            choose(data.characters[0])
        } else if (selected.value && !selected.value.avatar_url) {
            const existing = data.characters.find(row => row.name === selected.value?.character_name && row.world === selected.value.world)
            if (existing?.avatar_url) choose(existing)
        }
        hasMore.value = data.has_more
        nextPage++
    } catch {
        if (!request.signal.aborted) failed.value = true
    } finally {
        if (!request.signal.aborted) pending.value = false
    }
}

watch(search, () => {
    controller?.abort()
    clearTimeout(timer)
    nextPage = 1
    characters.value = []
    hasMore.value = false
    failed.value = false
    pending.value = true
    timer = setTimeout(load, 180)
})
onMounted(load)
onBeforeUnmount(() => { controller?.abort(); clearTimeout(timer) })
</script>

<template>
    <USelectMenu v-model:search-term="search" :items="items" value-key="value" ignore-filter
        :model-value="selected ? key(selected.character_name, selected.world) : undefined"
        :search-input="{ placeholder: t('party_finder.picker.search'), maxlength: 128 }"
        :aria-label="t('party_finder.picker.character')" :disabled="disabled" size="lg" class="w-full"
        :ui="{ base: 'rounded-xl px-3 py-2.5 pe-9 text-start', content: 'rounded-xl', item: 'rounded-lg', label: 'text-xs font-semibold text-muted' }"
        @update:model-value="select">
        <template #default>
            <UUser v-if="selected" :name="selected.character_name" :description="selected.world"
                :avatar="{ src: selected.avatar_url || undefined, alt: selected.character_name }"
                :ui="{ name: 'font-semibold text-highlighted', description: 'text-xs text-muted' }" />
            <span v-else class="flex items-center gap-2 text-muted">
                <UIcon :name="pending ? 'i-lucide-loader-circle' : 'i-lucide-user-round-search'" :class="{ 'animate-spin': pending }" />
                {{ t('party_finder.picker.select') }}
            </span>
        </template>
        <template #empty>
            {{ t(pending ? 'general.loading' : failed ? 'party_finder.picker.failed' : 'party_finder.picker.empty') }}
        </template>
        <template #content-bottom>
            <UButton v-if="failed || hasMore" variant="ghost" color="neutral" class="justify-center rounded-lg"
                :loading="pending" :label="t(failed ? 'groups.activities.management.messages.retry' : 'party_finder.picker.more')"
                @click="load" />
        </template>
    </USelectMenu>
</template>
