import { computed } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { route } from 'ziggy-js'

export function useRunFinderView() {
    const page = usePage()
    const onFindRuns = computed(() => page.component === 'Dashboard/Runs/Index')
    const calendarView = computed(() => onFindRuns.value
        && new URL(page.url, window.location.origin).searchParams.get('view') === 'calendar')

    function finderUrl(params = new URLSearchParams(), calendar = calendarView.value) {
        if (calendar) params.set('view', 'calendar')
        else params.delete('view')
        const path = route('dashboard.runs.index', {}, false)
        return params.size ? `${path}?${params}` : path
    }

    function toggleCalendar() {
        const params = new URL(page.url, window.location.origin).searchParams
        router.push({ url: finderUrl(params, !calendarView.value), preserveState: true, preserveScroll: false })
    }

    return { onFindRuns, calendarView, finderUrl, toggleCalendar }
}
