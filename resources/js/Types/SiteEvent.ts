export type EventLanguage = 'en' | 'de' | 'fr' | 'ja'
export type EventGroup = { id: number; slug: string; name: string }
export type EventActivity = {
    id: number
    name: Record<string, string>
    points: { key: string; label: Record<string, string> }[]
}
export type EventLeaderboard = {
    key: string
    stat: string
    rank_by: string
    activity_type_id: number | null
    milestone_key: string | null
    achievement_id: number | null
}
export type EventImage = { key: string; source: string | null; file: File | null }
export type EventRecord = {
    id: number
    revision: number
    slug: string
    translations: Partial<Record<EventLanguage, { title?: string | null; description?: string | null }>>
    page_key: string | null
    starts_at: string | null
    ends_at: string | null
    published_at: string | null
    group_mode: string
    group_ids: number[]
    public_only: boolean
    allow_external: boolean
    require_tag: boolean
    activity_type_ids: number[]
    tracking_sets: EventLeaderboard[]
    images: Record<string, string>
}
export type SiteEventEditorProps = {
    event: EventRecord | null
    selectedGroups: EventGroup[]
    activities: EventActivity[]
    pages: string[]
    stats: Record<string, string[]>
    imageKeys: string[]
    groupModes: string[]
}
export type EventList = {
    data: (Pick<EventRecord, 'id' | 'slug' | 'starts_at' | 'ends_at'> & {
        title: string
        published: boolean
        page_ready: boolean
    })[]
    total: number
    per_page: number
    current_page: number
}
