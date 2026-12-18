import type { LocalizedText } from './Common'
import type { DashboardHomeBannerDetails } from './Dashboard'

export type ProfileGroup = {
    id: number
    name: string
    icon: string | null
    datacenter: string | null
    region: string | null
    role: string
    home_url: string | null
    calendar_url: string | null
    resources_url: string | null
}

export type ProfileRunPage = {
    data: Array<{
        id: number
        title: string | null
        activity: LocalizedText | null
        group: string
        image: string | null
        starts_at: string
        status: string
        url: string | null
    }>
    next_cursor: { before_date: string; before_id: number } | null
}

export type ParticipationWeeks = DashboardHomeBannerDetails['weekly_participation']

export type AchievementType = 'activity' | 'group' | 'personal'

export type ProfileAchievement = {
    type: AchievementType
    current: number
    target: number
    earned_on?: string
}

export type ProfileAchievementsData = {
    catalog: Record<string, ProfileAchievement>
    showcase: string[]
    limit: number
}
