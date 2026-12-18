import { router, usePage } from '@inertiajs/vue3'
import { useToast } from '@nuxt/ui/composables'
import axios from 'axios'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { QueueApplication } from '@/Types/ActivityQueue'

export function useRosterApplicationDetails(groupSlug: () => string, activityId: () => number) {
    const page = usePage()
    const { t } = useI18n()
    const toast = useToast()
    const application = ref<QueueApplication | null>(null)
    const open = ref(false)
    const linkedId = computed(() => new URL(page.url, window.location.origin).searchParams.get('application'))

    function show(details: QueueApplication | null) {
        application.value = details
        open.value = details !== null
    }

    function close() {
        open.value = false
        if (linkedId.value === null) return
        const url = new URL(page.url, window.location.origin)
        url.searchParams.delete('application')
        router.replace({ url: url.pathname + url.search + url.hash, preserveState: true, preserveScroll: true })
    }

    function unavailable() {
        toast.add({ title: t('groups.activities.management.messages.load_application_failed'), color: 'error' })
    }

    watch([linkedId, groupSlug, activityId], async ([id, group, activity], previous, onCleanup) => {
        if (previous?.[0] != null) open.value = false
        if (id === null) return
        if (!/^[1-9]\d*$/.test(id) || !Number.isSafeInteger(Number(id))) {
            unavailable()
            return
        }

        const controller = new AbortController()
        onCleanup(() => controller.abort())
        try {
            const { data } = await axios.get<{ application: QueueApplication }>(
                route('groups.dashboard.activities.applicant-queue.application', { group, activity, application: id }),
                { signal: controller.signal },
            )
            if (!controller.signal.aborted) show(data.application)
        } catch {
            if (!controller.signal.aborted) unavailable()
        }
    }, { immediate: true })

    return { application, open, show, close }
}
