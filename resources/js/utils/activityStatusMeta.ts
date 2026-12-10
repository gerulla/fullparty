import type { ActivityIndexItem, ActivityStatus, ActivityStatusMeta, CalendarRunBadge } from "@/Types/ActivityCore"
import type { RunParticipationStatus } from '@/Types/RunParticipation'
import { RUN_PARTICIPATION_META } from '@/utils/runParticipationMeta'
import { getRunStatusIcon } from '@/utils/runStatusIcons'

const STATUS_META: Record<ActivityStatus, ActivityStatusMeta> = {
	draft: {
		color: 'neutral',
		icon: getRunStatusIcon('draft'),
		borderClass: 'border-t-zinc-950 dark:border-t-white',
		dotClass: 'bg-zinc-950 dark:bg-white',
	},
	scheduled: {
		color: 'warning',
		icon: getRunStatusIcon('scheduled'),
		borderClass: 'border-t-warning',
		dotClass: 'bg-warning',
	},
	assigned: {
		color: 'brand',
		icon: getRunStatusIcon('assigned'),
		borderClass: 'border-t-brand',
		dotClass: 'bg-brand',
	},
	upcoming: {
		color: 'imminent',
		icon: getRunStatusIcon('upcoming'),
		borderClass: 'border-t-imminent',
		dotClass: 'bg-imminent',
	},
	ongoing: {
		color: 'secondary',
		icon: getRunStatusIcon('ongoing'),
		borderClass: 'border-t-secondary',
		dotClass: 'bg-secondary',
	},
	complete: {
		color: 'success',
		icon: getRunStatusIcon('complete'),
		borderClass: 'border-t-success',
		dotClass: 'bg-success',
	},
	cancelled: {
		color: 'error',
		icon: getRunStatusIcon('cancelled'),
		borderClass: 'border-t-error',
		dotClass: 'bg-error',
	},
}

export const activityStatuses = Object.keys(STATUS_META) as ActivityStatus[]

const FALLBACK_META: ActivityStatusMeta = {
	color: 'neutral',
	icon: getRunStatusIcon(null),
	borderClass: 'border-t-default',
	dotClass: 'bg-default',
}

export const getActivityStatusMeta = (status: string): ActivityStatusMeta => (
	STATUS_META[status as ActivityStatus] ?? FALLBACK_META
);

export const getActivityStatusBorderClass = (status: string) => getActivityStatusMeta(status).borderClass;

export const getActivityStatusDotClass = (status: string) => getActivityStatusMeta(status).dotClass;

export const BOOKMARKED_RUN_META = {
	color: 'bookmarked',
	icon: getRunStatusIcon('bookmarked'),
	dotClass: 'bg-bookmarked',
	labelKey: 'groups.activities.legend.bookmarked',
} as const

export const FOLLOWING_RUN_META = {
	color: 'info',
	icon: 'i-lucide-bell-ring',
	labelKey: 'external_runs.following',
} as const

export function participationBadge(status: RunParticipationStatus) {
	const placement = status === 'approved' ? 'pending' : status
	return { ...RUN_PARTICIPATION_META[placement], labelKey: `runs.participation.statuses.${placement}` }
}

export function personalCalendarBadge(run: ActivityIndexItem, viewerId: number): CalendarRunBadge {
	if (run.participation_status) return participationBadge(run.participation_status)
	if (run.organized_by?.id === viewerId) return { color: 'secondary', icon: 'i-lucide-crown', labelKey: 'my_runs.hosted_by_me' }
	if (run.is_following) return FOLLOWING_RUN_META
	if (run.is_saved) return BOOKMARKED_RUN_META
	return { color: 'neutral', icon: 'i-lucide-user-round', labelKey: 'runs.participation.preview.not_applied' }
}

export function calendarStatusColor(color: string) {
	return color === 'neutral' ? 'var(--ui-text-highlighted)' : `var(--ui-${color})`
}

export function getCalendarRunStatus(run: Pick<ActivityIndexItem, 'status' | 'is_bookmark_only' | 'calendarBadge'>): CalendarRunBadge {
	if (run.calendarBadge) return run.calendarBadge
	return run.is_bookmark_only ? BOOKMARKED_RUN_META : {
		...getActivityStatusMeta(run.status),
		labelKey: `groups.activities.statuses.${run.status}`,
	}
}
