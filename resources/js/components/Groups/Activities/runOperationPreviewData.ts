import type { ActivityDetails, RecurringRunOptions, RunInviteCandidate } from '@/Types/ActivityManagement'

export const previewSeries: RecurringRunOptions = {
    mode: 'ongoing', remaining: null, future_count: 8, frequency: 'weekly',
    scheduled_ahead: 3, auto_schedule: true, max_fixed: 16, rolling_window: 8, revision: 'preview',
}

const attendees = [
    { name: 'Ari Vale', world: 'Lich', job: 'Warrior', code: 'war', phantom: 'Knight', status: null },
    { name: 'Liora Wynn', world: 'Phoenix', job: 'White Mage', code: 'whm', phantom: 'Bard', status: null },
    { name: 'Ren Solis', world: 'Odin', job: 'Samurai', code: 'sam', phantom: 'Thief', status: null },
    { name: 'Sera Voss', world: 'Shiva', job: 'Bard', code: 'brd', phantom: 'Ranger', status: 'pending' },
    { name: 'Tali Moon', world: 'Twintania', job: 'Summoner', code: 'smn', phantom: 'Oracle', status: 'declined' },
]

export function previewAttendance(run: ActivityDetails) {
    const roster = run.slots.filter(slot => !slot.is_bench && !slot.is_fill_in)
    const parties = [...new Map(roster.map(slot => [slot.group_key, { key: slot.group_key, label: slot.group_label }])).values()]
    const portraits = ['/images/roster/preview-ari.webp', '/images/roster/preview-liora.webp', '/images/roster/preview-ren.webp']
    return {
        non_member_count: 6,
        candidates: attendees.map(({ name, world, job, code, phantom, status }, index): RunInviteCandidate => ({
            user_id: index + 1,
            characters: [{
                id: index + 1, name, world, avatar_url: portraits[index] ?? null,
                party: parties.length > 1 ? parties[index % parties.length] : null,
                character_class: { name: job, icon_url: `/reference-icons/character-classes/icons/${code}.webp` },
                phantom_job: run.uses_group_phantom_compositions ? {
                    name: `Phantom ${phantom}`, icon_url: `/reference-icons/phantom-jobs/transparent-icons/phantom-${phantom.toLowerCase()}.webp`,
                } : null,
            }],
            can_invite: status === null,
            invitation: status ? { status } : null,
        })),
    }
}
