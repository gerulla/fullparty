import { computed, ref, shallowRef } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useObjectUrl } from '@vueuse/core'
import { useToast } from '@nuxt/ui/composables'
import axios from 'axios'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import type { PlayerPlatform } from '@/Types/Settings'

const steps = ['welcome', 'profile', 'platforms', 'email', 'next'] as const
type Step = typeof steps[number]
type ImageField = 'profile_picture' | 'background_image'
type Images = Partial<Record<ImageField, File>>

export function useWelcomeOnboarding(preview: boolean) {
    const page = usePage()
    const { t } = useI18n()
    const toast = useToast()
    const user = page.props.auth.user
    const shared = page.props.onboarding
    const initialStep = shared?.current_step as Step
    const step = ref<Step>(!preview && steps.includes(initialStep) ? initialStep : 'welcome')
    const index = computed(() => steps.indexOf(step.value))
    const open = ref(true)
    let nextDestination: string | undefined
    const saving = ref(false)
    const errors = ref<Record<string, string>>({})
    const savedName = ref(user.name)
    const name = ref(savedName.value)
    const files = shallowRef<Images>({})
    const savedFiles = shallowRef<Images>({})
    const photo = useObjectUrl(() => files.value.profile_picture ?? savedFiles.value.profile_picture)
    const cover = useObjectUrl(() => files.value.background_image ?? savedFiles.value.background_image)
    const platforms = ref<PlayerPlatform[]>(preview ? [] : [...(user.platforms ?? [])])
    let savedPlatforms: PlayerPlatform[] = [...platforms.value]
    const email = ref(preview ? false : Boolean(user.email_notifications))
    const connected = !preview && Boolean(user.discord_user_integration?.user_app_installed_at)

    function chooseImage(field: ImageField, file: File) {
        delete errors.value[field]
        files.value = { ...files.value, [field]: file }
    }

    function showError(error: unknown) {
        const messages: Record<string, string[]> | undefined = axios.isAxiosError(error) ? error.response?.data?.errors : undefined
        errors.value = messages
            ? Object.fromEntries(Object.entries(messages).map(([field, list]) => [field, list[0]]))
            : { request: t('dashboard.onboarding_v2.retry') }
    }

    async function move(direction: -1 | 1, skip = false) {
        const next = steps[index.value + direction]
        if (!next || saving.value) return
        const savingProfile = step.value === 'profile' && direction === 1 && !skip
        const data: Record<string, unknown> = { from_step: step.value, current_step: next }
        if (savingProfile) {
            if (!name.value.trim()) {
                errors.value.name = t('dashboard.onboarding_v2.name_required')
                return
            }
            if (name.value.trim() !== savedName.value) data.name = name.value.trim()
            Object.assign(data, files.value)
        }
        if (step.value === 'platforms' && direction === 1) data.platforms = platforms.value
        if (step.value === 'email' && direction === 1) data.email_notifications = email.value

        saving.value = true
        errors.value = {}
        try {
            if (!preview) {
                const url = route('onboarding.update')
                const response = savingProfile && Object.keys(files.value).length
                    ? await axios.postForm(url, { ...data, _method: 'PATCH' })
                    : await axios.patch(url, data)
                if (!response.data.onboarding.required) {
                    open.value = false
                    return
                }
                if (data.platforms && (platforms.value.length !== savedPlatforms.length || platforms.value.some(platform => !savedPlatforms.includes(platform)))) {
                    savedPlatforms = [...platforms.value]
                    toast.add({ title: t('settings.toasts.platforms_saved'), color: 'success', icon: 'i-lucide-circle-check' })
                }
            }
            if (savingProfile) {
                savedName.value = name.value.trim()
                savedFiles.value = { ...savedFiles.value, ...files.value }
            }
            name.value = savedName.value
            files.value = {}
            step.value = next
        } catch (error) {
            showError(error)
        } finally {
            saving.value = false
        }
    }

    async function complete(destination?: string) {
        if (saving.value) return
        if (preview) {
            open.value = false
            return
        }
        saving.value = true
        errors.value = {}
        try {
            await axios.post(route('onboarding.complete'))
            nextDestination = destination
            open.value = false
        } catch (error) {
            showError(error)
        } finally {
            saving.value = false
        }
    }

    function afterLeave() {
        if (nextDestination === 'discord-app.user.redirect') window.location.replace(route(nextDestination))
        else if (nextDestination) router.visit(route(nextDestination), { replace: true })
        else router.reload()
    }

    return {
        steps, index, step, open, saving, errors, name, platforms, email, connected,
        photo: computed(() => photo.value || user.avatar_url || user.primary_character?.avatar_url),
        cover: computed(() => cover.value || shared?.cover_url),
        chooseImage, move, complete, afterLeave,
    }
}
