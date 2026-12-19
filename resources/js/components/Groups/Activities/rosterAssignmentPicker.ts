import type { InjectionKey } from 'vue'
import type { QueueFilterField } from '@/Types/ActivityQueue'
import type { ActivitySlotFieldSelection } from '@/Types/ActivityHolsters'
import type { HolsterPairPlanner } from '@/Types/HolsterPlanner'
import { raidPositionCode, translateAssignmentLabel, translateCharacterClassName, translatePhantomJobName, translateRaidPositionName } from '@/utils/characterJobTranslations'

export type AssignmentFieldOption = {
    label: string
    value: string
    isFavorite?: boolean
    meta?: QueueFilterField['options'][number]['meta']
    positionCode?: string
}

export type AssignmentPickerField = {
    label: string
    source?: string | null
    items?: AssignmentFieldOption[]
    modelValue?: ActivitySlotFieldSelection
    multiple?: boolean
    allowTentative?: boolean
    disabled?: boolean
}

export type AssignmentPickerRequest = {
    field: AssignmentPickerField
    trigger: HTMLElement
} & (
    | { kind: 'options'; select: (value: string | string[]) => void }
    | { kind: 'holster'; planner: HolsterPairPlanner }
)

export const openAssignmentPicker: InjectionKey<(request: AssignmentPickerRequest) => void> = Symbol('openAssignmentPicker')

export function assignmentPickerSource(field: QueueFilterField) {
    if (field.source === 'static_options') {
        const key = field.application_key?.toLowerCase() ?? ''
        if ([key, field.key, field.label?.en].some(label => label?.toLowerCase().includes('position'))) return 'raid_positions'
        if (key.includes('party')) return 'party'
    }
    return field.source
}

type Translate = (key: string) => string

export function assignmentFieldLabel(t: Translate, field: QueueFilterField, label: string) {
    return translateAssignmentLabel(t, assignmentPickerSource(field), label)
}

export function assignmentOptionLabel(t: Translate, field: QueueFilterField, option: QueueFilterField['options'][number], fallback: string) {
    if (option.key === 'any') return fallback
    const name = option.label?.en || fallback
    switch (assignmentPickerSource(field)) {
        case 'character_classes': return translateCharacterClassName(t, { shorthand: option.meta?.shorthand, name }, fallback)
        case 'phantom_jobs': return translatePhantomJobName(t, { name }, fallback)
        case 'raid_positions': return translateRaidPositionName(t, { key: option.key, name }, fallback)
        default: return fallback
    }
}

export function assignmentOption(field: QueueFilterField, option: QueueFilterField['options'][number], label: string): AssignmentFieldOption {
    return {
        value: option.key,
        label,
        meta: option.meta,
        positionCode: assignmentPickerSource(field) === 'raid_positions'
            ? raidPositionCode({ key: option.key, name: option.label?.en })
            : undefined,
    }
}

// Multiple candidates for a single Phantom Job field are an editor plan, not a final selection.
export function assignmentFieldPayload(values: Record<string, ActivitySlotFieldSelection>, definitions: QueueFilterField[]) {
    const fields: Record<string, ActivitySlotFieldSelection | { tentative_phantom_jobs: string[] }> = { ...values }
    for (const field of definitions) {
        const picked = values[field.key]
        if (field.source === 'phantom_jobs' && field.type === 'single_select' && Array.isArray(picked)) {
            fields[field.key] = { tentative_phantom_jobs: picked }
        }
    }
    return fields
}
