import type { RunParticipationStatus } from './RunParticipation'

export type CalendarFilterStatus = Exclude<RunParticipationStatus, 'approved'> | 'bookmarked'
export type CalendarFilterOption = { id: number; label: string }

export type PersonalCalendarFilters = {
    statuses: CalendarFilterStatus[]
    activityTypes: CalendarFilterOption[]
    groups: CalendarFilterOption[]
    hostedByMe: boolean
}
