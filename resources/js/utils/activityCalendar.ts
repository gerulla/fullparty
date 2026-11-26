import type { ActivityCalendarDay, ActivityIndexItem } from "@/Types/ActivityCore"

export const createMonthStart = (date: Date) => new Date(date.getFullYear(), date.getMonth(), 1)

export const addCalendarDays = (date: Date, days: number) =>
	new Date(date.getFullYear(), date.getMonth(), date.getDate() + days)

export const startOfCalendarWeek = (date: Date) => addCalendarDays(date, -((date.getDay() + 6) % 7))

export const toLocalDateKey = (date: Date) => {
	const year = date.getFullYear()
	const month = `${date.getMonth() + 1}`.padStart(2, '0')
	const day = `${date.getDate()}`.padStart(2, '0')

	return `${year}-${month}-${day}`
}

export const toDisplayDateKey = (date: Date, timeZone?: string) => {
	if (!timeZone) {
		return toLocalDateKey(date)
	}

	const parts = new Intl.DateTimeFormat('en-CA', {
		timeZone,
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
	}).formatToParts(date)

	const year = parts.find((part) => part.type === 'year')?.value ?? '0000'
	const month = parts.find((part) => part.type === 'month')?.value ?? '01'
	const day = parts.find((part) => part.type === 'day')?.value ?? '01'

	return `${year}-${month}-${day}`
}

export const createDateFromLocalKey = (dateKey: string) => {
	const [year, month, day] = dateKey.split('-').map(Number)

	return new Date(year, month - 1, day)
}

export const sortActivitiesByStart = (activities: ActivityIndexItem[]) => (
	activities.slice().sort((left, right) => {
		return new Date(left.starts_at ?? 0).getTime() - new Date(right.starts_at ?? 0).getTime()
	})
)

export const groupActivitiesByDisplayDate = (activities: ActivityIndexItem[], timeZone?: string) => {
	return activities.reduce<Record<string, ActivityIndexItem[]>>((map, activity) => {
		if (!activity.starts_at) {
			return map
		}

		const key = toDisplayDateKey(new Date(activity.starts_at), timeZone)
		map[key] ??= []
		map[key].push(activity)

		return map
	}, {})
}

export const groupActivitiesByLocalDate = (activities: ActivityIndexItem[]) => groupActivitiesByDisplayDate(activities)

export const buildMonthCalendarDays = (
	activityMap: Record<string, ActivityIndexItem[]>,
	monthCursor: Date,
	todayKey = toLocalDateKey(new Date()),
): ActivityCalendarDay[] => {
	const monthStart = createMonthStart(monthCursor)
	return buildCalendarWeeks(activityMap, monthStart, 6, todayKey, monthStart.getMonth())
}

export function buildCalendarWeeks(
	activityMap: Record<string, ActivityIndexItem[]>,
	anchorDate: Date,
	weeks: number,
	todayKey = toLocalDateKey(new Date()),
	highlightMonth?: number,
): ActivityCalendarDay[] {
	const rangeStart = startOfCalendarWeek(anchorDate)

	return Array.from({ length: weeks * 7 }, (_, index) => {
		const date = addCalendarDays(rangeStart, index)
		const key = toLocalDateKey(date)

		return {
			key,
			date,
			isCurrentMonth: highlightMonth == null || date.getMonth() === highlightMonth,
			isToday: key === todayKey,
			activities: sortActivitiesByStart(activityMap[key] ?? []),
		}
	})
}

export const buildWeekCalendarDays = (activities: Record<string, ActivityIndexItem[]>, anchor: Date, todayKey?: string) =>
	buildCalendarWeeks(activities, anchor, 1, todayKey)
