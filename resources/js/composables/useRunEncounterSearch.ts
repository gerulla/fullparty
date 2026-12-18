import axios from 'axios'
import { computed, onScopeDispose, ref, shallowRef, watch, type Ref } from 'vue'
import { route } from 'ziggy-js'
import type { ActivityTypeOption } from '@/Types/ActivityCore'

export function useRunEncounterSearch(group: Ref<string>, suggestions: Ref<ActivityTypeOption[]>) {
    const query = ref('')
    const difficulty = ref('all')
    const term = computed(() => query.value.trim())
    const searching = computed(() => !!term.value || difficulty.value !== 'all')
    const matches = shallowRef<ActivityTypeOption[]>([])
    const results = computed(() => searching.value ? matches.value : suggestions.value)
    const loading = ref(false)
    const failed = ref(false)
    const hasMore = ref(false)
    let nextPage = 1
    let request: AbortController | undefined
    let timer: ReturnType<typeof setTimeout> | undefined

    function cancel() {
        clearTimeout(timer)
        request?.abort()
    }

    async function load() {
        const controller = new AbortController()
        request = controller
        loading.value = true
        failed.value = false
        try {
            const { data } = await axios.get<{ activities: ActivityTypeOption[]; hasMore: boolean }>(
                route('groups.dashboard.activities.create.encounters', { group: group.value }), {
                    params: { q: term.value || undefined, difficulty: difficulty.value === 'all' ? undefined : difficulty.value, page: nextPage },
                    signal: controller.signal,
                })
            if (controller.signal.aborted) return
            matches.value = [...matches.value, ...data.activities]
            hasMore.value = data.hasMore
            nextPage++
        } catch {
            if (!controller.signal.aborted) failed.value = true
        } finally {
            if (!controller.signal.aborted) loading.value = false
        }
    }

    watch([term, difficulty, group], () => {
        cancel()
        matches.value = []
        nextPage = 1
        hasMore.value = false
        failed.value = false
        loading.value = searching.value
        if (searching.value) timer = setTimeout(load, 220)
    })
    onScopeDispose(cancel)

    return { query, difficulty, results, loading, failed, hasMore, load }
}
