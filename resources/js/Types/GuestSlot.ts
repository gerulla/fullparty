import type { GuestCharacterSearchResult, GuestWorldOption } from './ActivityApplications'
import type { ActivitySlot } from './ActivityRoster'
import type { ActivitySlotFieldSelection } from './ActivityHolsters'

export type GuestSlotSearch = {
    groupSlug: string
    activityId: number
    worlds: GuestWorldOption[]
}

export type GuestJobOptions = {
    character_classes: string[] | null
    phantom_jobs: string[] | null
}

export type GuestSlotCharacter = { character: GuestCharacterSearchResult; jobs: GuestJobOptions }
export type GuestSlotRegistration = { registration_id: number; slot: ActivitySlot | null; can_withdraw: boolean; manage_url: string }

export type SelfAssignmentSelection = {
    slotId: number
    fieldValues: Record<string, ActivitySlotFieldSelection>
} & ({ characterId: number } | { guest: GuestCharacterSearchResult })
