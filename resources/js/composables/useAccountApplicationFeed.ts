import axios from 'axios'
import { computed, onScopeDispose, ref, shallowRef, watch } from 'vue'
import { useEventListener } from '@vueuse/core'
import { route } from 'ziggy-js'
import type { AccountApplicationPage } from '@/Types/ActivityCore'

export function useAccountApplicationFeed(initial: () => AccountApplicationPage) {
    const rows = shallowRef(initial().data)
    const cursor = shallowRef(initial().next_cursor)
    const search = ref('')
    const autoLoad = ref(false)
    const loading = ref(false)
    const failed = ref(false)
    let marker: Element | null = null
    let frame: number | null = null
    const markerIndex = ref(-1)
    let controller: AbortController | null = null
    let debounce: ReturnType<typeof setTimeout>

    function reset() {
        clearTimeout(debounce)
        controller?.abort()
        controller = null
        loading.value = false
        failed.value = false
        autoLoad.value = false
        markerIndex.value = -1
        marker = null
        if (frame !== null) cancelAnimationFrame(frame)
        frame = null
    }

    async function fetchPage(append: boolean) {
        if (controller || (append && !cursor.value)) return
        const request = new AbortController()
        controller = request
        loading.value = true
        failed.value = false
        try {
            const { data } = await axios.get<AccountApplicationPage>(route('account.applications.feed'), {
                params: { search: search.value.trim() || undefined, ...(append ? cursor.value : {}) },
                signal: request.signal,
            })
            if (request.signal.aborted) return
            const previousLength = append ? rows.value.length : 0
            rows.value = append ? [...rows.value, ...data.data] : data.data
            cursor.value = data.next_cursor
            autoLoad.value = append
            // The tenth ticket of the newly appended batch is 30, then 50, then 70…
            markerIndex.value = append && data.next_cursor ? previousLength + 9 : -1
        } catch {
            if (!request.signal.aborted) failed.value = true
        } finally {
            if (controller === request) {
                loading.value = false
                controller = null
            }
        }
    }

    function resetResults() {
        reset()
        if (!search.value.trim()) {
            rows.value = initial().data
            cursor.value = initial().next_cursor
            return
        }
        rows.value = []
        cursor.value = null
        loading.value = true
        debounce = setTimeout(() => void fetchPage(false), 250)
    }

    watch([search, initial], resetResults)
    // A scroll-bar drag or End key can jump completely over a one-pixel observer target.
    function checkScroll() {
        if (!marker || !autoLoad.value || !cursor.value || failed.value || loading.value || frame !== null) return
        frame = requestAnimationFrame(() => {
            frame = null
            if (marker && marker.getBoundingClientRect().bottom <= document.documentElement.clientHeight) void fetchPage(true)
        })
    }

    useEventListener('scroll', checkScroll, { passive: true })
    useEventListener('resize', checkScroll)
    onScopeDispose(reset)

    return {
        rows, search, loading, failed, markerIndex,
        hasMore: computed(() => cursor.value !== null),
        showLoadButton: computed(() => failed.value || (!!cursor.value && !autoLoad.value)),
        setMarker(element: Element | null) {
            marker = element
            checkScroll()
        },
        loadMore: () => fetchPage(!!cursor.value),
    }
}
