import axios from 'axios'
import { computed, ref, watch } from 'vue'
import type { ManualAssignmentOption } from '@/Types/ActivityQueue'

export function useManualAssignmentCharacters(optionsUrl: () => string | null, initialCharacterId: () => number | null | undefined) {
    const search = ref('')
    const query = computed(() => {
        const term = search.value.trim()
        return Array.from(term).length >= 2 ? term : ''
    })
    const characters = ref<ManualAssignmentOption[]>([])
    const selectedCharacter = ref<ManualAssignmentOption | null>(null)
    const loading = ref(false)
    const failed = ref(false)
    const hasMore = ref(false)
    let initial: ManualAssignmentOption[] | null = null
    let nextPage = 1
    let controller: AbortController | undefined

    async function load() {
        const url = optionsUrl()
        if (!url) return

        controller?.abort()
        const request = new AbortController()
        controller = request
        loading.value = true
        failed.value = false
        try {
            const { data } = await axios.get<{ characters: ManualAssignmentOption[]; has_more: boolean }>(url, {
                params: query.value ? { search: query.value, page: nextPage } : undefined,
                signal: request.signal,
            })
            if (request.signal.aborted) return
            if (!query.value) {
                const id = initialCharacterId()
                selectedCharacter.value = data.characters.find(character => character.id === id) ?? null
                if (id != null && !selectedCharacter.value) {
                    failed.value = true
                    return
                }
                initial = data.characters
            }
            characters.value = nextPage === 1 ? data.characters : [...characters.value, ...data.characters]
            hasMore.value = data.has_more
            nextPage++
        } catch {
            if (!request.signal.aborted) failed.value = true
        } finally {
            if (!request.signal.aborted) loading.value = false
        }
    }

    watch(optionsUrl, () => {
        search.value = ''
        initial = null
        selectedCharacter.value = null
    })

    watch([optionsUrl, query], ([url, term], _, onCleanup) => {
        nextPage = 1
        failed.value = false
        hasMore.value = false
        characters.value = !term && initial ? initial : []
        loading.value = false
        if (!url || (!term && initial)) return

        loading.value = true
        const timer = setTimeout(load, term ? 250 : 0)
        onCleanup(() => {
            clearTimeout(timer)
            controller?.abort()
        })
    }, { immediate: true })

    return { search, query, characters, selectedCharacter, loading, failed, hasMore, load }
}
