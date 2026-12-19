import { router, useForm } from '@inertiajs/vue3'
import { useToast } from '@nuxt/ui/composables'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import { useConfirmationModal } from '@/composables/useConfirmationModal'
import type { EventImage, EventLanguage, SiteEventEditorProps } from '@/Types/SiteEvent'

export function useSiteEventEditor(props: SiteEventEditorProps) {
    const { t } = useI18n()
    const toast = useToast()
    const confirmation = useConfirmationModal()
    const languages: EventLanguage[] = ['en', 'de', 'fr', 'ja']
    const language = ref<EventLanguage>('en')
    const transitioning = ref(false)

    function initial() {
        const event = props.event
        const translations = {} as Record<EventLanguage, { title: string; description: string }>
        for (const lang of languages) {
            const text = event?.translations[lang]
            translations[lang] = { title: text?.title ?? '', description: text?.description ?? '' }
        }
        const keys = [...new Set([...props.imageKeys, ...Object.keys(event?.images ?? {})])]
        const images: EventImage[] = keys.map(key => ({ key, source: event?.images[key] ? key : null, file: null }))
        return {
            revision: event?.revision ?? null,
            slug: event?.slug ?? '',
            translations,
            page_key: event?.page_key ?? '',
            starts_at: event?.starts_at ?? '',
            ends_at: event?.ends_at ?? '',
            group_mode: event?.group_mode ?? 'all',
            group_ids: [...(event?.group_ids ?? [])],
            public_only: event?.public_only ?? true,
            allow_external: event?.allow_external ?? false,
            require_tag: event?.require_tag ?? true,
            activity_type_ids: [...(event?.activity_type_ids ?? [])],
            tracking_sets: event?.tracking_sets.map(set => ({ ...set })) ?? [],
            images,
        }
    }

    const form = useForm(initial())
    const busy = computed(() => form.processing || transitioning.value)
    const errors = computed(() => [...new Set(Object.values(form.errors))])
    function reset() {
        form.defaults(initial())
        form.reset()
        form.clearErrors()
    }
    function save() {
        if (busy.value) return
        const id = props.event?.id
        const url = id ? route('admin.events.update', { siteEvent: id }) : route('admin.events.store')
        form.transform(data => ({
            ...data,
            ...(id ? { _method: 'put' } : {}),
            group_ids: data.group_mode === 'selected' ? data.group_ids : [],
            images: data.images.filter((image, i) => image.file || image.source || i >= props.imageKeys.length),
        })).post(url, {
            preserveScroll: true,
            onSuccess: () => {
                reset()
                toast.add({ title: t('site_events.saved'), color: 'success' })
            },
            onError: issues => {
                if (issues['translations.en.title']) language.value = 'en'
                toast.add({ title: Object.values(issues)[0], color: 'error' })
            },
        })
    }

    function transition(action: 'publish' | 'unpublish') {
        if (!props.event || busy.value || form.isDirty) return
        transitioning.value = true
        form.clearErrors()
        router.post(route('admin.events.transition', { siteEvent: props.event.id, action }), { revision: form.revision }, {
            preserveScroll: true,
            onSuccess: () => {
                reset()
                toast.add({ title: t('site_events.audit.' + (action === 'publish' ? 'published' : 'unpublished')), color: 'success' })
            },
            onError: issues => form.setError(issues),
            onFinish: () => { transitioning.value = false },
        })
    }

    function remove() {
        const event = props.event
        if (!event || busy.value) return
        confirmation.open({
            title: t('site_events.confirm_delete', { title: event.translations.en?.title }),
            description: '',
            warningText: t('site_events.delete_help'),
            severity: 'warning',
            confirmLabel: t('general.delete'),
            confirmIcon: 'i-lucide-trash-2',
            onConfirm: ({ patch }) => new Promise<boolean>(resolve => {
                patch({ confirmLoading: true })
                router.delete(route('admin.events.destroy', { siteEvent: event.id }), {
                    data: { revision: form.revision },
                    onSuccess: () => {
                        toast.add({ title: t('site_events.audit.deleted'), color: 'success' })
                        resolve(true)
                    },
                    onError: issues => toast.add({ title: Object.values(issues)[0], color: 'error' }),
                    onFinish: () => { patch({ confirmLoading: false }); resolve(false) },
                })
            }),
        })
    }

    return { form, language, languages, busy, errors, save, transition, remove }
}
