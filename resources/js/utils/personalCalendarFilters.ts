import type { ActivityIndexItem } from '@/Types/ActivityCore'
import type { PersonalCalendarFilters } from '@/Types/PersonalCalendar'

export function emptyCalendarFilters(): PersonalCalendarFilters {
    return { statuses: [], activityTypes: [], groups: [], hostedByMe: false }
}

export function filterPersonalCalendar(runs: ActivityIndexItem[], filters: PersonalCalendarFilters, userId?: number) {
    const statuses = new Set(filters.statuses)
    const types = new Set(filters.activityTypes.map(type => type.id))
    const groups = new Set(filters.groups.map(group => group.id))
    if (!statuses.size && !types.size && !groups.size && !filters.hostedByMe) return runs

    return runs.filter(run => {
        if (filters.hostedByMe && (!userId || run.organized_by?.id !== userId)) return false
        if (types.size && (run.activity_type.id == null || !types.has(run.activity_type.id))) return false
        if (groups.size && (!run.group || !groups.has(run.group.id))) return false
        if (!statuses.size || (statuses.has('bookmarked') && run.is_saved)) return true
        if (statuses.has('following') && run.is_following) return true

        const status = run.participation_status === 'approved' ? 'pending' : run.participation_status
        return !!status && statuses.has(status)
    })
}
