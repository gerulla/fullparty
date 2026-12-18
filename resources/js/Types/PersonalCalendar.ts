import type { RunParticipationStatus } from './RunParticipation'

export type CalendarFilterStatus = RunParticipationStatus | 'bookmarked' | 'following'
export type CalendarFilterOption = { id: number; label: string }

export type PersonalCalendarFilters = {
    statuses: CalendarFilterStatus[]
    activityTypes: CalendarFilterOption[]
    groups: CalendarFilterOption[]
    hostedByMe: boolean
}
