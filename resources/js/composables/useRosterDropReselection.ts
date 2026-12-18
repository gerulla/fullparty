import { computed, onScopeDispose, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@nuxt/ui/composables'
import type { ActivityDetails } from '@/Types/ActivityManagement'
import type { QueueFilterField } from '@/Types/ActivityQueue'
import type { ActivitySlot, RosterChoiceMismatch, RosterClassProgress, RosterClassProgressResponse, RosterDropSelection, RosterMove, RosterShortcutField } from '@/Types/ActivityRoster'
import type { RadialMenuItem, RadialMenuRequest } from '@/Types/Shared'
import { localizedValue } from '@/utils/localizedValue'
import { applicationIncludesChoice, rosterChoiceKeys } from '@/utils/rosterApplicationChoices'
import { raidPositionCode, translateCharacterClassName, translatePhantomJobName, translateRaidPositionName } from '@/utils/characterJobTranslations'
import { rosterDesktopMedia } from '@/composables/useRosterPointerGestures'
import { rosterReassignmentMode } from '@/components/Groups/Activities/rosterDragData'

type Option = QueueFilterField['options'][number]
type Step = { menu: RadialMenuRequest; select: (key: string) => void; skip: () => void }
type Selection = Pick<RosterDropSelection, 'mode' | 'position' | 'classId'>
type Point = { x: number; y: number }

const roles = [
    { key: 'tank', matches: ['tank'], color: 'var(--color-blue-400)', image: '/role-icons/tank.png' },
    { key: 'healer', matches: ['healer'], color: 'var(--color-green-400)', image: '/role-icons/healer.png' },
    { key: 'melee', matches: ['melee dps'], color: 'var(--color-rose-400)', image: '/role-icons/melee_dps.png' },
    { key: 'ranged', matches: ['physical ranged dps', 'magic ranged dps'], color: 'var(--color-purple-400)', image: '/role-icons/ranged_dps.png' },
]
const roleOf = (role?: string | null) => roles.find(group => group.matches.includes(role ?? ''))

export function useRosterDropReselection(
    activity: () => ActivityDetails | null | undefined,
    move: (slots: RosterMove, selection?: RosterDropSelection) => Promise<boolean>,
    edit: (slot: ActivitySlot, selection: Selection & { phantomJobId?: string }) => Promise<boolean>,
    fetchProgress: (slotId: number, signal: AbortSignal) => Promise<RosterClassProgressResponse>,
    warn: (slotId: number, characterId: number, mismatch: RosterChoiceMismatch, seatGroup: Element | null) => void,
) {
    const { t, locale } = useI18n()
    const toast = useToast()
    const menu = shallowRef<RadialMenuRequest | null>(null)
    const steps: Step[] = []
    let request: AbortController | undefined

    function cancel() {
        request?.abort()
        request = undefined
        steps.length = 0
        menu.value = null
    }

    function back() {
        if (steps.length < 2) return
        steps.pop()
        menu.value = steps[steps.length - 1].menu
    }

    function select(key: string) {
        const step = steps.at(-1)
        if (step && !step.menu.loading && step.menu.items.some(item => item.key === key && !item.disabled)) step.select(key)
    }

    async function drop(slots: RosterMove, event: DragEvent) {
        cancel()
        const run = activity()
        const mode = rosterReassignmentMode(event)
        if (!mode || !matchMedia(rosterDesktopMedia).matches || !run) return move(slots)

        const source = run.slots.find(slot => slot.id === slots.sourceSlotId)
        const target = run.slots.find(slot => slot.id === slots.targetSlotId)
        if (!source?.assigned_character_id || !target || target.assigned_character_id || source.slot_kind !== 'roster' || target.slot_kind !== 'roster') return move(slots)
        const tokens = { sourceToken: source.state_token, targetToken: target.state_token }
        return open(run, source, target, mode, { x: event.clientX, y: event.clientY }, 'move', selection => move(slots, { ...tokens, ...selection }))
    }

    function shortcut(slot: ActivitySlot, field: RosterShortcutField, filtered: boolean, point: Point) {
        const run = activity()
        if (!run || menu.value || !slot.assigned_character_id || slot.is_bench) return
        if (field === 'phantom') {
            const jobs = slot.field_values.find(value => value.tentative_phantom_jobs?.length)?.tentative_phantom_jobs
            if (!jobs?.length || !['draft', 'scheduled'].includes(run.status)) return
            const next: RadialMenuRequest = {
                ...point, label: t('groups.activities.management.tentative_jobs.final'),
                items: jobs.map(job => ({
                    key: String(job.id), label: translatePhantomJobName(t, job, job.name),
                    image: job.icon_url ?? undefined, icon: 'i-lucide-venetian-mask', color: 'var(--ui-primary)',
                })),
            }
            steps.push({ menu: next, skip: cancel, select: key => {
                cancel()
                void edit(slot, { mode: 'slot', phantomJobId: key })
            } })
            menu.value = next
            return
        }
        void open(run, slot, slot, filtered ? 'slot' : 'unrestricted', point, field, selection => edit(slot, selection))
    }

    async function open(run: ActivityDetails, source: ActivitySlot, target: ActivitySlot, mode: Selection['mode'], origin: Point,
        action: 'move' | RosterShortcutField, save: (selection: Selection) => Promise<boolean>) {
        const characterId = source.assigned_character_id!
        // The Assignments tab shows each seat twice. Keep feedback beside the seat the host used.
        const seatGroup = document.elementFromPoint(origin.x, origin.y)?.closest('[data-roster-cell]')?.parentElement ?? null
        const positions = target.shift_drop_positions
        const positionField = run.slot_field_definitions.find(field => field.key === positions?.field)
        const classField = run.slot_field_definitions.find(field => field.source === 'character_classes' && target.field_values.some(value => value.field_key === field.key))
        if (!positionField && !classField) return action === 'move' && save({ mode })
        const snapshot = shallowRef<RosterClassProgressResponse | null>(null)
        const answers = computed(() => snapshot.value?.application_choices
            ? Object.fromEntries(Object.entries(snapshot.value.application_choices).map(([key, value]) => [key, rosterChoiceKeys(value)]))
            : null)
        const controller = request = new AbortController()
        const labelOf = (field: QueueFilterField) => localizedValue(field.label, locale.value, 'en')

        function matches(field: QueueFilterField | undefined, key?: string) {
            if (!answers.value || !field?.application_key || key === undefined) return undefined
            return applicationIncludesChoice(answers.value[field.application_key] ?? [], key)
        }

        function show(label: string, options: () => RadialMenuItem[], onSelect: Step['select'], skip: Step['skip']) {
            const items = computed(() => options().map(item => item.applicationMatch === undefined ? item : {
                ...item, description: [item.description, t(item.applicationMatch
                    ? 'groups.activities.management.messages.on_application'
                    : 'groups.activities.management.messages.outside_application')].filter(Boolean).join(', '),
            }))
            if (!items.value.length) {
                toast.add({ title: t('groups.activities.management.messages.no_reselection_options'), color: 'warning' })
                skip()
                return
            }
            const next = {
                ...origin, label, canGoBack: steps.length > 0,
                get items() { return items.value },
                get loading() { return !snapshot.value },
            }
            steps.push({ menu: next, select: onSelect, skip })
            menu.value = next
        }

        async function commit(position?: string, classId?: string) {
            const outsideClass = matches(classField, classId) === false
            const outsidePosition = matches(positionField, position) === false
            cancel()
            if (action !== 'move' && position === undefined && classId === undefined) return
            if (await save({ mode, position, classId }) && (outsideClass || outsidePosition)) {
                warn(target.id, characterId, outsideClass && outsidePosition ? 'both' : outsideClass ? 'class' : 'position', seatGroup)
            }
        }

        function chooseClass(position?: Option) {
            if (!classField) return commit(position?.key)
            const role = position?.meta?.class_role
            const allowedRoles = mode === 'slot' ? (role ? [role] : target.shift_drop_class_roles) : null
            const classes = classField.options.filter(option => !allowedRoles || allowedRoles.includes(option.meta?.role ?? ''))
            const classLabel = labelOf(classField)
            const skipClass = () => commit(position?.key)
            function showClasses(options: Option[]) {
                show(classLabel, () => options.map(option => withClassProgress({
                    key: option.key,
                    label: translateCharacterClassName(t, { shorthand: option.meta?.shorthand, name: option.label?.en }, localizedValue(option.label, locale.value)),
                    image: option.meta?.flaticon_url || option.meta?.icon_url || undefined,
                    icon: 'i-lucide-swords',
                    color: roleOf(option.meta?.role)?.color,
                    applicationMatch: matches(classField, option.key),
                }, snapshot.value?.classes)), key => commit(position?.key, key), skipClass)
            }
            const groups = [...new Set(classes.map(option => roleOf(option.meta?.role)?.key ?? 'other'))]
            if (mode === 'slot' && groups.length === 1) return showClasses(classes)
            const ordered = [...roles, { key: 'other', color: undefined, image: '/role-icons/dps.png' }].filter(group => groups.includes(group.key))
            const groupClasses = (key: string) => classes.filter(option => (roleOf(option.meta?.role)?.key ?? 'other') === key)
            show(t('groups.activities.management.messages.choose_class_role'), () => ordered.map(({ key, color, image }) => ({
                key, label: t('groups.activities.application.class_picker.categories.' + key), color, image,
                applicationMatch: answers.value && classField.application_key ? groupClasses(key).some(option => matches(classField, option.key)) : undefined,
            })), key => showClasses(groupClasses(key)), skipClass)
        }

        function showPositions(options: Option[], field: QueueFilterField) {
            show(labelOf(field), () => options.map(option => {
                const position = { key: option.key, name: option.label?.en }
                const code = raidPositionCode(position).toUpperCase()
                return {
                    key: option.key, shortLabel: code.length <= 3 ? code : undefined,
                    label: translateRaidPositionName(t, position, localizedValue(option.label, locale.value, 'en')),
                    color: roleOf(option.meta?.class_role)?.color,
                    applicationMatch: matches(field, option.key),
                }
            }), key => action === 'position' ? commit(key) : chooseClass(options.find(option => option.key === key)),
            () => action === 'move' ? chooseClass() : cancel())
        }

        const options = positionField?.options.filter(option => option.key !== 'any' && (mode === 'unrestricted' || positions?.keys.includes(option.key)))
        // A position-only move with one possible position still needs the submitted answer before saving.
        const automatic = action === 'move' && options?.length === 1 && !classField
        if (!automatic) {
            if (action === 'class') chooseClass()
            else if (positionField && options && (action === 'position' || options.length !== 1)) showPositions(options, positionField)
            else chooseClass(options?.[0])
        }
        if (controller.signal.aborted) return
        try {
            const data = await fetchProgress(source.id, controller.signal)
            if (controller.signal.aborted) return
            if (data.character_id !== characterId) throw new Error('Roster occupant changed')
            snapshot.value = data
            if (automatic) return commit(options[0].key)
        } catch {
            if (controller.signal.aborted) return
            cancel()
            toast.add({ title: t('groups.activities.management.messages.load_slot_assignment_failed'), color: 'error' })
        }
    }

    function withClassProgress(item: RadialMenuItem, progress?: RosterClassProgress): RadialMenuItem {
        const job = progress?.[item.key]
        if (!job) return item
        const level = job.level
        const description = [
            job.is_preferred && t('characters.card.preferred'),
            level != null && t('characters.card.level', { level }),
        ].filter(Boolean).join(', ')
        return { ...item, caption: level?.toString(), favorite: job.is_preferred, description, disabled: level === 0 }
    }

    onScopeDispose(cancel)
    return { menu, drop, shortcut, select, back, skip: () => steps.at(-1)?.skip(), cancel }
}
