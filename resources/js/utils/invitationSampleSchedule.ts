import type { GroupDashboardActivity, GroupDashboardContentItem } from '@/Types/Groups'

// The invitation uses the real group home. Its schedule is local scenery with no destination URLs.
const encounters = [
    { name: 'groups.index.content.forked_tower_blood.title', image: '/prereqimages/forked.jpg' },
    { name: 'dashboard.character_panel.performance.encounter', image: '/prereqimages/chaotic.webp' },
]
const focuses = ['progression', 'reclears', 'farming']

export function invitationSampleSchedule(today: Date, locale: string, t: (key: string) => string) {
    const calendar_activities = Array.from({ length: 15 }, (_, index): GroupDashboardActivity => {
        const type = index % encounters.length
        const encounter = encounters[type]
        const date = new Date(today)
        date.setUTCDate(date.getUTCDate() + 1 + Math.floor(index / 3))
        date.setUTCHours(17 + index % 3, 0, 0, 0)
        return {
            id: index + 1, title: t('groups.index.create_modal.fields.primary_focuses.options.' + focuses[index % focuses.length]),
            status: 'scheduled', starts_at: date.toISOString(), duration_hours: 2,
            beginner_friendly: false, is_recurring: false,
            activity_type: { id: type + 1, slug: null, draft_name: { [locale]: t(encounter.name) } },
            image_urls: [encounter.image], banner_image_url: encounter.image, small_image_url: encounter.image,
            target_prog_point_key: null, target_prog_point_label: null, organized_by: null, organized_by_character: null,
            slot_count: 48, application_count: 8 + index, applicant_avatars: [], is_public: true, is_saved: false,
            can_bookmark: false, can_view_overview: false, can_apply: false, secret_key: null, needs_application: true,
            allow_guest_applications: false, has_existing_application: false, participation_status: null,
            created_at: null, updated_at: null, links: { view: '#', apply: null },
        }
    })
    const content_items = encounters.map((encounter, index): GroupDashboardContentItem => {
        const runs = calendar_activities.filter(run => run.activity_type.id === index + 1)
        return {
            key: encounter.name, activity_name: t(encounter.name), activity_type_id: null,
            activity_image_url: encounter.image, activity_banner_image_url: encounter.image,
            active_runs: runs.length, total_runs: runs.length, completed_runs: 0,
            last_run_at: null, next_run_at: runs[0]?.starts_at ?? null,
        }
    })
    return { calendar_activities, content_items }
}
