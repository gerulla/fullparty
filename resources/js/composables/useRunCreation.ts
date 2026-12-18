import { useForm, usePage } from '@inertiajs/vue3'
import { computed, reactive, ref, shallowRef, toRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { route } from 'ziggy-js'
import { useActivityFormFields } from '@/components/Groups/Activities/useActivityFormFields'
import { useRunStartTime } from '@/composables/useRunStartTime'
import type { ActivityTypeOption } from '@/Types/ActivityCore'
import type { RunCreationData, RunWizardPage } from '@/Types/RunCreation'
import { localizedValue } from '@/utils/localizedValue'
import { emptyJoiningInstructions, validJoiningInstructions } from '@/utils/runJoiningInstructions'

const runCreationSteps = ['activity', 'info', 'access', 'schedule', 'joining', 'miscellaneous', 'review'] as const
const editableFields = [
    'title', 'notes', 'organized_by_user_id', 'organized_by_character_id', 'target_prog_point_key',
    'datacenter', 'starts_at', 'duration_hours', 'run_style', 'intensity', 'min_item_level', 'beginner_friendly',
    'is_public', 'allow_guest_applications', 'external_signup_url',
] as const satisfies readonly (keyof RunCreationData)[]

const fieldSteps = {
    activity_type_id: 'activity',
    title: 'info', organized_by_user_id: 'info', organized_by_character_id: 'info', target_prog_point_key: 'info', datacenter: 'info', notes: 'info',
    is_public: 'access', needs_application: 'access', allow_guest_applications: 'access', status: 'access',
    starts_at: 'schedule', duration_hours: 'schedule', frequency: 'schedule', recurrence: 'schedule', occurrences: 'schedule', recurrence_timezone: 'schedule',
    scheduled_ahead: 'schedule', auto_schedule: 'schedule',
    externally_managed: 'access', external_signup_url: 'access',
    joining_instructions: 'joining', save_joining_defaults: 'joining',
    intensity: 'miscellaneous', run_style: 'miscellaneous', beginner_friendly: 'miscellaneous', min_item_level: 'miscellaneous',
} satisfies Record<keyof RunCreationData | 'recurrence_timezone', typeof runCreationSteps[number]>

export function useRunCreation(props: RunWizardPage) {
    const { locale, t } = useI18n()
    const page = usePage()
    const initial = props.activityTypes[0]
    const host = props.organizerCharacters[0]
    const run = 'activity' in props ? props.activity : null
    const creation = 'prefilledStartsAt' in props ? props : null
    const steps = run ? runCreationSteps.filter(key => key !== 'activity' && (key !== 'access' || run.status === 'draft' || !!run.external_signup_url)) : runCreationSteps
    const form = useForm<RunCreationData>({
        joining_instructions: run ? run.joining_instructions : { ...(creation?.joiningDefaults ?? emptyJoiningInstructions()) },
        save_joining_defaults: false,
        externally_managed: !!run?.external_signup_url, external_signup_url: run?.external_signup_url ?? '',
        activity_type_id: run ? run.activity_type_id : initial?.id ?? null,
        organized_by_user_id: run ? run.organized_by_user_id : host?.user_id ?? null,
        organized_by_character_id: run ? run.organized_by_character_id : host?.id ?? null,
        title: run?.title ?? '', notes: run?.notes ?? '',
        status: run?.status ?? 'draft', target_prog_point_key: run?.target_prog_point_key ?? null,
        starts_at: run?.starts_at ?? creation?.prefilledStartsAt ?? null, duration_hours: run?.duration_hours ?? 2,
        datacenter: run ? run.datacenter : props.group.datacenter,
        frequency: null, recurrence: 'count', occurrences: 4, scheduled_ahead: null, auto_schedule: false,
        intensity: run?.intensity ?? props.activityOptions.intensities[0] ?? 'casual', run_style: run?.run_style ?? props.activityOptions.runStyles[0] ?? 'progression',
        min_item_level: run ? run.min_item_level : initial?.default_min_item_level ?? null, beginner_friendly: run?.beginner_friendly ?? false,
        is_public: run?.is_public ?? false, needs_application: run?.needs_application ?? true, allow_guest_applications: run?.allow_guest_applications ?? false,
    })
    const selected = shallowRef<ActivityTypeOption | undefined>(initial)
    const fields = reactive(useActivityFormFields(computed(() => selected.value ? [selected.value] : []), toRef(props, 'organizerCharacters'), form, { mode: run ? 'edit' : 'create' }))
    const original = form.data()
    const startTime = useRunStartTime(toRef(form, 'starts_at'))
    const { displayTimeZone, startInstant, invalidLocalTime } = startTime
    function setStartTime(day: string, hour: string, minute: string) {
        startTime.setStartInput(`${day}T${hour}:${minute}`)
        if (startInstant.value) form.clearErrors('starts_at')
    }
    const activityName = (activity: ActivityTypeOption) => localizedValue(activity.draft_name, locale.value, String(page.props.locale?.fallback ?? 'en')) || activity.slug
    const target = computed(() => selected.value?.prog_points.find(p => p.key === form.target_prog_point_key))
    const artwork = computed(() => target.value?.banner_image_url || selected.value?.banner_image_url || selected.value?.small_image_url)
    const title = computed(() => form.title.trim() || (selected.value ? activityName(selected.value) : t('groups.activities.create.summary.no_type')))
    const itemLevelEnabled = ref(form.min_item_level !== null)
    let itemLevelEdited = false
    let previousItemLevel = form.min_item_level
    function selectActivity(activity: ActivityTypeOption) {
        selected.value = activity
        form.activity_type_id = activity.id
        if (!itemLevelEdited) {
            form.min_item_level = activity.default_min_item_level
            itemLevelEnabled.value = form.min_item_level !== null
            previousItemLevel = form.min_item_level
        }
    }
    function toggleItemLevel(enabled: boolean) {
        itemLevelEdited = true
        itemLevelEnabled.value = enabled
        form.min_item_level = enabled ? previousItemLevel : null
    }
    function setItemLevel(value: number | string | null) {
        itemLevelEdited = true
        form.min_item_level = value === '' || value === null ? null : Number(value)
        previousItemLevel = form.min_item_level
    }
    const durationOption = ref<number | 'custom'>(fields.durationPresets.some(hours => hours === form.duration_hours) ? form.duration_hours : 'custom')
    let customHours = durationOption.value === 'custom' ? form.duration_hours : 4
    function selectDuration(option: number | 'custom') {
        if (durationOption.value === 'custom') customHours = form.duration_hours
        durationOption.value = option
        form.duration_hours = option === 'custom' ? customHours : option
    }
    function setPublic(value: boolean) {
        form.is_public = value
        if (!value) form.allow_guest_applications = false
    }

    const occurrencesAhead = creation?.recurrenceLookahead ?? 0
    const maxFixedOccurrences = creation?.maxFixedOccurrences ?? 0
    const calendarCount = computed(() => form.recurrence === 'ongoing' ? occurrencesAhead
        : Math.min(Math.max(0, Math.trunc(Number(form.occurrences) || 0)), maxFixedOccurrences))
    const scheduledAhead = computed({
        get: () => form.status === 'draft' ? 0 : Math.min(form.scheduled_ahead ?? calendarCount.value, calendarCount.value),
        set: (count: number) => {
            form.status = count > 0 ? 'scheduled' : 'draft'
            form.scheduled_ahead = count === 0 || count === calendarCount.value ? null : count
            if (count === 0) form.auto_schedule = false
        },
    })

    const step = ref(0)
    const visited = ref(run ? steps.length - 1 : 0)
    const activeStep = computed(() => steps[step.value])
    const isLastStep = computed(() => step.value === steps.length - 1)
    const validExternalUrl = computed(() => {
        try {
            return ['https:', 'http:'].includes(new URL(form.external_signup_url.trim()).protocol)
        } catch {
            return false
        }
    })
    const stepValid = computed(() => ({
        activity: !!selected.value,
        info: (!!form.organized_by_character_id || (run && !run.organized_by_character_id)) && (!!form.datacenter || (run && !run.datacenter)),
        access: !!form.status && (!form.externally_managed || validExternalUrl.value),
        joining: validJoiningInstructions(form.joining_instructions),
        schedule: !invalidLocalTime.value && (!!startInstant.value || (run && !run.starts_at)) && form.duration_hours >= 1 && form.duration_hours <= 24 && Number.isInteger(form.duration_hours * 2)
            && (!form.frequency || form.recurrence === 'ongoing' || (Number.isInteger(form.occurrences) && Number(form.occurrences) >= 2 && Number(form.occurrences) <= maxFixedOccurrences)),
        miscellaneous: !!form.run_style && !!form.intensity &&
            (!itemLevelEnabled.value || (form.min_item_level !== null && Number.isInteger(form.min_item_level) && form.min_item_level >= 1 && form.min_item_level <= 9999)),
        review: true,
    }))
    function goTo(index: number) {
        if (form.processing || index < 0 || index >= steps.length) return
        if (index > step.value && steps.slice(0, index).some(key => !stepValid.value[key])) return
        step.value = index
        visited.value = Math.max(visited.value, index)
    }
    function advance() {
        if (form.processing) return
        if (!isLastStep.value) return goTo(step.value + 1)
        const invalid = steps.findIndex(key => !stepValid.value[key])
        if (invalid >= 0) return goTo(invalid)
        const onError = (errors: Record<string, string>) => {
            const affectedSteps = Object.keys(errors).map(key => fieldSteps[key.split('.')[0] as keyof typeof fieldSteps])
            const first = steps.findIndex(key => affectedSteps.includes(key))
            if (first >= 0) step.value = first
        }
        if (run) {
            form.transform(data => {
                const changes: Partial<RunCreationData> = Object.fromEntries(editableFields.filter(key => data[key] !== original[key]).map(key => [key, data[key]]))
                if (JSON.stringify(data.joining_instructions) !== JSON.stringify(original.joining_instructions)) {
                    changes.joining_instructions = data.joining_instructions
                }
                if ('organized_by_character_id' in changes || 'organized_by_user_id' in changes) {
                    changes.organized_by_user_id = data.organized_by_user_id
                    changes.organized_by_character_id = data.organized_by_character_id
                }
                return changes
            }).put(route('groups.dashboard.activities.update', { group: props.group.slug, activity: run.id }), { onError })
            return
        }
        form.transform(({ frequency, recurrence, occurrences, scheduled_ahead, auto_schedule, ...data }) => frequency ? {
            ...data, frequency, recurrence, occurrences: recurrence === 'count' ? occurrences : null,
            scheduled_ahead: scheduledAhead.value, auto_schedule: scheduledAhead.value > 0 && auto_schedule,
            recurrence_timezone: displayTimeZone.value ?? Intl.DateTimeFormat().resolvedOptions().timeZone,
        } : data).post(route('groups.dashboard.activities.store', { group: props.group.slug }), { onError })
    }
    return reactive({
        form, fields, selected, target, artwork, title, activityName, selectActivity, setPublic,
        occurrencesAhead, maxFixedOccurrences, calendarCount, scheduledAhead, steps, run,
        ...startTime, setStartTime,
        itemLevelEnabled, toggleItemLevel, setItemLevel, durationOption, selectDuration,
        step, activeStep, isLastStep, visited, stepValid, goTo, advance,
    })
}

export type RunCreationEditor = ReturnType<typeof useRunCreation>
