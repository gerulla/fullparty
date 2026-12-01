import type { ActivityFormShape, ActivityMetadataOptions, ActivityTypeOption, OrganizerCharacterOption } from '@/Types/ActivityCore'

type RunWizardContext = {
    group: { slug: string; name: string; datacenter: string | null }
    activityTypes: ActivityTypeOption[]
    organizerCharacters: OrganizerCharacterOption[]
    activityOptions: ActivityMetadataOptions
}

export type RunCreationPage = RunWizardContext & {
    recurrenceLookahead: number
    maxFixedOccurrences: number
    difficulties: string[]
    prefilledStartsAt: string | null
}

export type RunEditPage = RunWizardContext & {
    activity: Omit<ActivityFormShape, 'title' | 'notes' | 'duration_hours'> & {
        id: number
        title: string | null
        notes: string | null
        duration_hours: number | null
        organizer_name: string | null
        is_public: boolean
        needs_application: boolean
        allow_guest_applications: boolean
        is_recurring: boolean
    }
}

export type RunWizardPage = RunCreationPage | RunEditPage

export type RunCreationData = ActivityFormShape & {
    frequency: 'daily' | 'weekly' | 'fortnightly' | 'monthly' | null
    recurrence: 'count' | 'ongoing'
    occurrences: number | null
    scheduled_ahead: number | null
    auto_schedule: boolean
    is_public: boolean
    needs_application: boolean
    allow_guest_applications: boolean
}
