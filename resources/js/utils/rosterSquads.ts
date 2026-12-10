import type { RosterSquadChange, RosterSquadMember, RosterSquadStatus } from '@/Types/ActivityManagement'
import type { ActivitySlot } from '@/Types/ActivityRoster'

export function updateSquadMembers(members: RosterSquadMember[], change?: RosterSquadChange) {
    if (!change) return members
    const remaining = members.filter(member => member.application_id !== change.application_id)
    if (change.squad_id !== null) remaining.push(change)
    return remaining
}

export function rosterSquads(members: RosterSquadMember[], slots: ActivitySlot[]) {
    const byApplication = new Map(members.map(member => [member.application_id, member.squad_id]))
    const bySquad = new Map<number, {
        members: RosterSquadMember[]
        placed: Set<number>
        parties: Set<string>
        status: RosterSquadStatus
    }>()
    const bySlot = new Map<number, number>()
    for (const member of members) {
        const squad = bySquad.get(member.squad_id)
        if (squad) squad.members.push(member)
        else bySquad.set(member.squad_id, { members: [member], placed: new Set(), parties: new Set(), status: 'waiting' })
    }
    for (const slot of slots) {
        const application = slot.assignment_application_id
        if (slot.assigned_character_id == null || application == null) continue
        const squad = byApplication.get(application)
        if (squad === undefined) continue
        bySlot.set(slot.id, squad)
        const party = slot.slot_kind === 'fill_in' ? slot.filled_group_key : slot.group_key
        if (slot.slot_kind === 'bench' || !party) continue
        const group = bySquad.get(squad)!
        group.parties.add(party)
        group.placed.add(application)
    }
    for (const squad of bySquad.values()) {
        if (squad.parties.size > 1) squad.status = 'split'
        else if (squad.placed.size === squad.members.length) squad.status = 'together'
        else if (squad.placed.size > 1) squad.status = 'partial'
    }
    return { bySquad, bySlot }
}
