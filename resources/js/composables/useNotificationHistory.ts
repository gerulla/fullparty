import { router } from '@inertiajs/vue3'
import axios from 'axios'
import { computed, onScopeDispose, ref, shallowRef, watch } from 'vue'
import { route } from 'ziggy-js'
import type { NotificationHistoryFilters, NotificationPageData } from '@/Types/Notifications'

export function useNotificationHistory(initial: NotificationPageData, filters: NotificationHistoryFilters) {
    const search = ref(filters.q ?? '')
    const status = ref<'all' | 'read' | 'unread'>(filters.status ?? 'all')
    const category = ref(filters.category ?? 'all')
    const items = shallowRef(initial.items)
    const pagination = shallowRef(initial.pagination)
    const loading = ref(false)
    const appending = ref(false)
    const failed = ref(false)
    const filtered = computed(() => Boolean(search.value.trim()) || status.value !== 'all' || category.value !== 'all')
    let active: AbortController | null = null
    let timer: ReturnType<typeof setTimeout>

    function cancel() {
        clearTimeout(timer)
        active?.abort()
        active = null
    }

    async function fetchPage(append = false) {
        if (append && (loading.value || !pagination.value.next_page)) return
        cancel()
        const request = new AbortController()
        active = request
        loading.value = true
        appending.value = append
        failed.value = false
        const query = {
            q: search.value.trim() || undefined,
            status: status.value === 'all' ? undefined : status.value,
            category: category.value === 'all' ? undefined : category.value,
        }
        try {
            const { data } = await axios.get<NotificationPageData>(route('account.notifications.feed'), {
                params: { ...query, page: append ? pagination.value.next_page : 1 },
                signal: request.signal,
            })
            if (request.signal.aborted) return
            if (append) {
                const seen = new Set(items.value.map(item => item.id))
                items.value = [...items.value, ...data.items.filter(item => !seen.has(item.id))]
            } else {
                items.value = data.items
                router.replace({
                    url: route('account.notifications.index', { _query: query }, false),
                    props: current => ({ ...current, filters: query, notificationsPage: data }),
                    preserveState: true,
                    preserveScroll: true,
                })
            }
            pagination.value = data.pagination
        } catch {
            if (!request.signal.aborted) failed.value = true
        } finally {
            if (active === request) {
                active = null
                loading.value = false
            }
        }
    }

    watch([search, status, category], ([q, readState, topic], [, oldReadState, oldTopic]) => {
        cancel()
        loading.value = true
        failed.value = false
        appending.value = false
        timer = setTimeout(() => void fetchPage(), q && readState === oldReadState && topic === oldTopic ? 250 : 0)
    })

    function reset() {
        search.value = ''
        status.value = 'all'
        category.value = 'all'
    }

    function markedAllRead(updated: NotificationPageData, unreadCount: number) {
        if (status.value !== 'all' || unreadCount > 0) {
            items.value = updated.items
            pagination.value = updated.pagination
        } else {
            const now = new Date().toISOString()
            items.value = items.value.map(item => ({ ...item, is_unread: false, read_at: item.read_at ?? now }))
        }
    }

    onScopeDispose(cancel)
    return { search, status, category, items, pagination, filtered, loading, appending, failed, fetchPage, reset, markedAllRead }
}
